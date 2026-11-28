#!/usr/bin/env python3
"""מריץ תרחיש בדיקה על האמולטור: מעבר בין חלוניות, לחיצות מהירות, פרופיל ילדים. שומר צילומי מסך ולוגים."""
import subprocess, time, re, os, sys, html
OUT = "perf-out"; os.makedirs(OUT, exist_ok=True)
PKG = "com.tbm.iptv"
log = open(f"{OUT}/drive.log", "a", encoding="utf-8")
def P(*a):
    s = " ".join(str(x) for x in a); print(s, flush=True); log.write(s + "\n"); log.flush()
def adb(*a, timeout=60):
    try: return subprocess.run(["adb", *a], capture_output=True, timeout=timeout).stdout
    except Exception as e: P("adb err", a, e); return b""
def sh(cmd, timeout=60): return adb("shell", cmd, timeout=timeout).decode("utf-8", "replace")
def shot(name):
    open(f"{OUT}/{name}.png", "wb").write(adb("exec-out", "screencap", "-p", timeout=30)); P("shot", name)
def nodes():
    sh("uiautomator dump /sdcard/ui.xml >/dev/null 2>&1", timeout=40)
    x = sh("cat /sdcard/ui.xml")
    out = []
    for m in re.finditer(r'<node [^>]*?text="([^"]*)"[^>]*?content-desc="([^"]*)"[^>]*?bounds="\[(\d+),(\d+)\]\[(\d+),(\d+)\]"', x):
        t = html.unescape(m.group(1) or m.group(2))
        if t: out.append((t, (int(m.group(3)) + int(m.group(5))) // 2, (int(m.group(4)) + int(m.group(6))) // 2))
    return out
def texts(): return [n[0] for n in nodes()]
def tap_text(label):
    for t, x, y in nodes():
        if t.strip() == label:
            sh(f"input tap {x} {y}"); P("tap", label, x, y); return (x, y)
    P("NOT FOUND", label); return None
def key(*codes): sh("input keyevent " + " ".join(str(c) for c in codes))
def wait_text(label, secs):
    t0 = time.time()
    while time.time() - t0 < secs:
        if any(label in t for t in texts()): P("found", label, int(time.time() - t0), "s"); return True
        time.sleep(4)
    P("timeout waiting", label); return False
def launch(seed, clear=True):
    # מסך כמו בסטרימר (Mi Box 3): 1920x1080, xhdpi
    pass
    sh(f"am force-stop {PKG}")
    if clear: sh(f"pm clear {PKG}")
    sh(f"setprop debug.tbm.seed http://10.0.2.2:8000/{seed}"); sh("setprop debug.tbm.perf 1"); sh("setprop debug.tbm.lowmem 1"); sh("setprop debug.tbm.perfms 80")
    adb("logcat", "-c")
    sh(f"monkey -p {PKG} -c android.intent.category.LEANBACK_LAUNCHER 1")
    time.sleep(3)
def enter(profile, seed="seed.json"):
    """עובר את מסכי הפתיחה: התחברות (אולי אחר כך) ובורר הפרופילים"""
    t0 = time.time()
    while time.time() - t0 < 240:
        tx = texts()
        if "סרטים" in tx and "מי צופה?" not in tx: P("home after", int(time.time() - t0), "s"); return True
        if "אולי אחר כך" in tx: tap_text("אולי אחר כך"); time.sleep(3); continue
        if "כניסה עם Xtream Codes" in tx: P("seed missed – relaunch"); launch(seed); time.sleep(20); continue
        if "חשבון וסנכרון" in tx and "מי צופה?" not in tx: key(4); P("skip account"); time.sleep(3); continue
        if "מי צופה?" in tx: tap_text(profile); time.sleep(5); continue
        time.sleep(4)
    P("enter timeout; texts:", texts()[:40]); return False
def dumplog(name):
    l = adb("logcat", "-d", "-v", "time", timeout=60).decode("utf-8", "replace")
    keep = [x for x in l.splitlines() if "TBMPERF" in x or "ANR in" in x or "FATAL" in x or "AndroidRuntime" in x or " E/" in x and PKG in x]
    open(f"{OUT}/{name}-logcat.txt", "w").write("\n".join(keep)); open(f"{OUT}/{name}-logcat-full.txt", "w").write(l[-400000:])
    blocks = [x for x in keep if "BLOCK" in x]
    for f in [x for x in keep if "FATAL" in x or "AndroidRuntime" in x][:12]: P("   !", f[:300])
    P(f"[{name}] blocks>80ms: {len(blocks)}; ANR lines: {sum('ANR in' in x for x in keep)}; FATAL: {sum('FATAL' in x for x in keep)}")
    for b in sorted(blocks, key=lambda s: -int(re.search(r'BLOCK (\d+)ms', s).group(1)))[:25]: P("   ", b[b.find('BLOCK'):][:400])

phase = sys.argv[1] if len(sys.argv) > 1 else "all"
sections = ["בית", "טלוויזיה", "סרטים", "סדרות"]

if phase in ("all", "main"):
    launch("seed.json")
    for i in range(6): time.sleep(15); shot(f"main-start-{i}")
    P("texts:", texts()[:60])
    enter("Tamir"); time.sleep(10); shot("main-home"); P("home texts:", texts()[:50])
    dumplog("main-load"); adb("logcat", "-c")
    for s in sections + ["סרטים", "סדרות", "ערוצים", "בית"]:
        tap_text(s); time.sleep(4); shot(f"main-sec-{s}")
    dumplog("main-switch"); adb("logcat", "-c")
    # לחיצות מהירות בין חלוניות
    pos = {}
    for t, x, y in nodes():
        if t in sections: pos[t] = (x, y)
    P("rail", pos)
    for r in range(4):
        for s in sections:
            if s in pos: sh(f"input tap {pos[s][0]} {pos[s][1]}"); time.sleep(0.15)
    time.sleep(8); shot("main-after-rapid-taps")
    for r in range(3):
        key(*([22] * 8)); key(*([21] * 8)); key(*([20] * 6)); key(*([19] * 6))
    time.sleep(8); shot("main-after-rapid-keys")
    dumplog("main-rapid"); adb("logcat", "-c")
    # פתיחת קטגוריה, סרט, חזרה
    tap_text("סרטים"); time.sleep(4)
    tap_text("📂 קטגוריות הספק"); time.sleep(4); shot("main-cats"); P("cats:", texts()[:30])
    for t, x, y in nodes():
        if "(" in t and ")" in t and len(t) > 6: sh(f"input tap {x} {y}"); P("open", t); break
    time.sleep(6); shot("main-details"); P("details:", texts()[:25])
    key(4); time.sleep(4); key(4); time.sleep(4); shot("main-back")
    tap_text("סדרות"); time.sleep(4)
    for t, x, y in nodes():
        if "(" in t and ")" in t and len(t) > 6: sh(f"input tap {x} {y}"); P("open", t); break
    time.sleep(6); shot("ser-details"); P("ser details:", texts()[:25]); key(4); time.sleep(4)
    tap_text("חיפוש"); time.sleep(3); sh("input text Love"); time.sleep(5); shot("search"); P("search:", texts()[:20])
    dumplog("main-nav")
    P("alive:", PKG in sh("pidof " + PKG) or sh("pidof " + PKG).strip() != "")

if phase in ("all", "main"):
    # פתיחה מחדש (בלי למחוק נתונים) – אמור להיות מהיר: הכל מהזיכרון במכשיר
    launch("seed.json", clear=False)
    t0 = time.time(); enter("Tamir"); P("RESTART home after", int(time.time() - t0), "s")
    # מעבר מהיר סרטים↔סדרות מיד אחרי הפתיחה (בזמן טעינה)
    for r in range(5):
        tap_text("סרטים"); time.sleep(0.4); tap_text("סדרות"); time.sleep(0.4)
    time.sleep(6); shot("restart-rapid"); P("restart texts:", texts()[:25])
    dumplog("restart"); P("alive after restart:", sh("pidof " + PKG).strip() != "")

if phase in ("all", "kids"):
    launch("seed_kids.json")
    time.sleep(20); enter("ילדים", "seed_kids.json")
    t0 = time.time()
    while time.time() - t0 < 120 and not any("Cars" in t or "Moana" in t or "Frozen" in t for t in texts()): time.sleep(3)
    P("KIDS content after", int(time.time() - t0), "s")
    for i in range(8): time.sleep(15); shot(f"kids-{i}"); P(f"kids t={15*(i+1)}s:", [t for t in texts() if len(t) > 1][:25])
    # מעבר בין חלוניות בפרופיל ילדים
    for s_ in ["סרטים", "סדרות", "ערוצים", "בית", "סרטים", "בית"]:
        tap_text(s_); time.sleep(4); shot(f"kids-sec-{s_}"); P(f"kids {s_}:", [t for t in texts() if len(t) > 1][:15])
    dumplog("kids")
    # פתיחה מחדש בפרופיל ילדים
    launch("seed_kids.json", clear=False); time.sleep(5); enter("ילדים", "seed_kids.json")
    t0 = time.time()
    while time.time() - t0 < 120 and not any("Cars" in t or "Moana" in t or "Frozen" in t for t in texts()): time.sleep(2)
    P("KIDS RESTART content after", int(time.time() - t0), "s")
    dumplog("kids-restart")

def mem():
    m = sh(f"dumpsys meminfo {PKG}", timeout=40)
    g = lambda k: (re.search(rf"^\s*{k}:\s+(\d+)", m, re.M) or [None, "?"])[1]
    return f"java={g('Java Heap')}K native={g('Native Heap')}K gfx={g('Graphics')}K total={g('TOTAL')}K"

def focus_poster():
    """מעביר את הסימון לפוסטר הראשון: לוחץ עליו ונכנס, וחוזר אחורה (הסימון חוזר לפוסטר)"""
    for t, x, y in nodes():
        if re.search(r"\(\d{4}\)", t) and y > 200:
            sh(f"input tap {x} {y}"); P("focus via", t, x, y); time.sleep(5); key(4); time.sleep(4); return True
    P("no poster to focus"); return False

def scroll_test(tag, downs=70):
    """גלילה בשלט בין שורות הקטגוריות (פוסטרים אמיתיים) – כמו שתמיר עושה בסטרימר"""
    focus_poster(); shot(f"{tag}-start")
    pid0 = sh("pidof " + PKG).strip(); P(f"[{tag}] pid", pid0, mem())
    deaths = 0
    for i in range(downs):
        key(20); time.sleep(0.45)
        if i % 7 == 3: key(*([22] * 6)); time.sleep(0.4); key(*([21] * 6))
        if i % 10 == 9:
            pid = sh("pidof " + PKG).strip()
            P(f"[{tag}] down {i + 1}: pid={pid or 'DEAD'} {mem() if pid else ''}")
            if pid != pid0:
                deaths += 1; P(f"[{tag}] !!! PROCESS DIED/RESTARTED at down {i + 1}"); shot(f"{tag}-died-{i + 1}")
                break
    for i in range(downs // 2):
        key(19); time.sleep(0.3)
    time.sleep(3); shot(f"{tag}-end")
    pid = sh("pidof " + PKG).strip()
    if pid != pid0: deaths += 1
    l = adb("logcat", "-d", "-v", "time", timeout=60).decode("utf-8", "replace")
    bad = [x for x in l.splitlines() if any(k in x for k in ("Fatal signal", "FATAL", "OutOfMemory", "lowmemorykiller", "lmkd",
           f"Process {PKG}", "has died", "ANR in", "Out of memory", "GraphicBuffer", "Failed to allocate", "AndroidRuntime"))]
    open(f"{OUT}/{tag}-logcat-full.txt", "w").write(l[-600000:])
    for b in bad[:40]: P("   !", b[:300])
    P(f"[{tag}] RESULT deaths={deaths} alive={bool(pid)} {mem() if pid else ''}")
    return deaths

if phase in ("all", "scroll"):
    launch("seed.json")
    time.sleep(30); enter("Tamir"); time.sleep(20)
    adb("logcat", "-c")
    tap_text("סרטים"); time.sleep(8); shot("scroll-movies")
    d1 = scroll_test("movies-curated")
    if sh("pidof " + PKG).strip() == "": launch("seed.json", clear=False); time.sleep(10); enter("Tamir"); time.sleep(10)
    adb("logcat", "-c"); tap_text("סרטים"); time.sleep(5); tap_text("📂 קטגוריות הספק"); time.sleep(8); shot("scroll-provider")
    d2 = scroll_test("movies-provider", 90)
    if sh("pidof " + PKG).strip() == "": launch("seed.json", clear=False); time.sleep(10); enter("Tamir"); time.sleep(10)
    adb("logcat", "-c"); tap_text("סדרות"); time.sleep(8)
    d3 = scroll_test("series", 70)
    P(f"SCROLL SUMMARY deaths: curated={d1} provider={d2} series={d3}")

if phase in ("all", "scroll", "play"):
    # ניגון סרט אמיתי במצב סטרימר חלש: צריך להתחיל תוך כמה שניות (בלי שורת "טוען" ארוכה)
    adb("logcat", "-c")
    tap_text("סרטים"); time.sleep(6)
    opened = False
    for t, x, y in nodes():
        if re.search(r"\(\d{4}\)", t) and y > 200: sh(f"input tap {x} {y}"); P("open movie", t); opened = True; break
    time.sleep(6); P("details:", [t for t in texts() if len(t) > 1][:20])
    tap_text("נגן") or tap_text("המשך")
    for i in range(6):
        time.sleep(5); tx = texts(); d = [t for t in tx if "בבאפר" in t or "buffered" in t]
        P(f"play t={5 * (i + 1)}s diag={d[:1]} mem={mem()}")
    shot("play-20s")
    l = adb("logcat", "-d", "-v", "time", timeout=60).decode("utf-8", "replace")
    for x in l.splitlines():
        if any(k in x for k in ("ExoPlayerImpl", "MediaCodec", "PlaybackException", "TBMPERF", "AudioTrack")) and (" E/" in x or " W/" in x): P("   play:", x[-220:])
    sh("dumpsys media_session | grep -i -E 'state=|position' | head -5", timeout=30)
    key(4); time.sleep(3); key(4); time.sleep(3)

if phase in ("all", "scroll", "epg"):
    # מדריך שידורים: מסך הטלוויזיה, זיכרון, ופתיחה מחדש (המדריך אמור להיפתח מהדיסק בלי בנייה מחדש)
    adb("logcat", "-c")
    tap_text("טלוויזיה"); time.sleep(10); shot("epg-tv"); P("tv texts:", [t for t in texts() if len(t) > 2][:30])
    for i in range(30): key(20); time.sleep(0.3)
    time.sleep(3); shot("epg-tv-scrolled"); P("epg mem", mem())
    l = adb("logcat", "-d", "-v", "time", timeout=60).decode("utf-8", "replace")
    for x in l.splitlines():
        if "EPG" in x and "TBMPERF" in x: P("   ", x[-200:])
    blocks = [x for x in l.splitlines() if "BLOCK" in x]
    P(f"[epg-tv] blocks>80ms: {len(blocks)}"); [P("   ", b[b.find('BLOCK'):][:300]) for b in blocks[:10]]
    launch("seed.json", clear=False); t0 = time.time(); enter("Tamir"); time.sleep(15)
    tap_text("טלוויזיה"); time.sleep(8); shot("epg-restart")
    l = adb("logcat", "-d", "-v", "time", timeout=60).decode("utf-8", "replace")
    for x in l.splitlines():
        if "EPG" in x and "TBMPERF" in x: P("   restart:", x[-200:])
    P("EPG RESTART mem", mem(), "tv texts:", [t for t in texts() if len(t) > 2][:20])
