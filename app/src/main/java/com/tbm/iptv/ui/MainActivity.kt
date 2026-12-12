package com.tbm.iptv.ui

import androidx.compose.foundation.layout.Column
import androidx.compose.ui.focus.focusRequester
import androidx.compose.foundation.layout.widthIn
import com.tbm.iptv.L

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import androidx.activity.compose.BackHandler
import androidx.compose.material.icons.filled.AspectRatio
import androidx.compose.foundation.gestures.detectDragGestures
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.foundation.layout.offset
import androidx.activity.enableEdgeToEdge
import androidx.activity.compose.setContent
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Forward10
import androidx.compose.material.icons.filled.OpenInFull
import androidx.compose.material.icons.filled.Pause
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material.icons.filled.Replay10
import androidx.compose.material.icons.filled.SkipNext
import androidx.compose.material.icons.filled.SkipPrevious
import androidx.compose.material3.Icon
import com.tbm.iptv.ui.TvIconButton as IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.ui.unit.sp
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import androidx.media3.ui.PlayerView
import com.tbm.iptv.data.Kind
import com.tbm.iptv.data.LoadState
import com.tbm.iptv.data.Parental
import com.tbm.iptv.data.PlayItem
import com.tbm.iptv.data.Prefs
import com.tbm.iptv.data.Repo
import com.tbm.iptv.data.SeriesItem
import com.tbm.iptv.player.PlayerHolder
import com.tbm.iptv.rec.Notif
import com.tbm.iptv.rec.Scheduler

sealed interface Screen {
    data object Home : Screen
    data object Playlists : Screen
    data object Profiles : Screen
    data class Settings(val page: String = "main") : Screen
    data class Groups(val kind: Kind) : Screen
    data class Series(val item: SeriesItem) : Screen
    data class Movie(val item: com.tbm.iptv.data.Channel) : Screen
    data object Account : Screen
    data class KidsContent(val profileId: String) : Screen
}

/** כפתור המיקרופון בשלט – כשהאפליקציה פתוחה הוא פותח את החיפוש הקולי שלנו (במקום Google Assistant) */
object VoiceBus {
    val req = androidx.compose.runtime.mutableIntStateOf(0)
    @Volatile var pending = false
}

class MainActivity : FragmentActivity() {
    override fun onKeyDown(keyCode: Int, event: android.view.KeyEvent?): Boolean {
        if (keyCode == android.view.KeyEvent.KEYCODE_SEARCH || keyCode == android.view.KeyEvent.KEYCODE_VOICE_ASSIST) {
            if (event?.repeatCount == 0) { VoiceBus.pending = true; VoiceBus.req.intValue++ }
            return true
        }
        return super.onKeyDown(keyCode, event)
    }
    override fun onSearchRequested(): Boolean { VoiceBus.pending = true; VoiceBus.req.intValue++; return true }

    override fun onCreate(savedInstanceState: Bundle?) {
        enableEdgeToEdge()
        super.onCreate(savedInstanceState)
        Notif.init(this)
        com.tbm.iptv.data.UpdatedReceiver.clear(this)
        Scheduler.rescheduleAll(this)
        if (Build.VERSION.SDK_INT >= 33 &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), 7)
        handleIntent(intent)
        setContent { AppTheme { AppRoot() } }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        handleIntent(intent)
    }

    /** פתיחה מהתראת תזכורת – מנגן את הערוץ */
    private fun handleIntent(i: Intent?) {
        val url = i?.getStringExtra("play_url") ?: return
        val title = i.getStringExtra("play_title") ?: ""
        i.removeExtra("play_url")
        Launcher.play(this, listOf(PlayItem(url, title, url, Kind.LIVE,
            epgId = i.getStringExtra("play_epg")?.ifBlank { null }, channelName = title)), 0)
    }

    override fun onResume() {
        super.onResume()
        // בדיקת עדכון גם בחזרה מהרקע (בסטרימר האפליקציה כמעט אף פעם לא נפתחת מאפס). מוגבל לפעם בשעה
        runCatching { com.tbm.iptv.data.Updater.autoCheck(this) }
        if (!com.tbm.iptv.Perf.testMode) runCatching { com.tbm.iptv.data.Devices.register(this) }
        runCatching { com.tbm.iptv.data.Repo.refreshIfStale() }
    }

    override fun onStop() {
        super.onStop()
        if (PlayerHolder.miniActive) PlayerHolder.current()?.pause()
    }

    override fun onDestroy() {
        if (isFinishing) {
            if (Prefs.clearHistoryOnExit) Prefs.clearHistory()
            if (PlayerHolder.miniActive) PlayerHolder.release()
        }
        super.onDestroy()
    }
}

/** מחוץ לשעות המותרות לילדים – מסך "לילה טוב" (קוד הורים פותח לשעה) */
@Composable
private fun KidsBedtime(onSwitch: () -> Unit) {
    var tick by remember { androidx.compose.runtime.mutableIntStateOf(0) }
    LaunchedEffect(Unit) { while (true) { kotlinx.coroutines.delay(30_000); tick++ } }
    Prefs.version.intValue; tick
    if (Prefs.kidsAllowedNow()) return
    val pid = Prefs.profileId
    androidx.compose.foundation.layout.Box(Modifier.fillMaxSize().background(androidx.compose.ui.graphics.Color(0xFF0B1630)),
        contentAlignment = androidx.compose.ui.Alignment.Center) {
        androidx.compose.foundation.layout.Column(horizontalAlignment = androidx.compose.ui.Alignment.CenterHorizontally) {
            androidx.compose.material3.Text("🌙", fontSize = 72.sp)
            androidx.compose.material3.Text(com.tbm.iptv.L("לילה טוב!"), fontSize = 34.sp, color = androidx.compose.ui.graphics.Color.White,
                fontWeight = androidx.compose.ui.text.font.FontWeight.Black)
            androidx.compose.material3.Text(com.tbm.iptv.L("אפשר לצפות בין {0} ל-{1}", Prefs.kidsFrom(pid), Prefs.kidsTo(pid)),
                fontSize = 16.sp, color = androidx.compose.ui.graphics.Color.White.copy(alpha = 0.8f))
            androidx.compose.foundation.layout.Spacer(Modifier.height(24.dp))
            com.tbm.iptv.ui.TvButton(onClick = { Parental.requireAlways(com.tbm.iptv.L("עוד שעה")) { Prefs.kidsOverride(1); tick++ } }) {
                androidx.compose.material3.Text(com.tbm.iptv.L("🔑 קוד הורים – עוד שעה"))
            }
            com.tbm.iptv.ui.TvTextButton(onClick = onSwitch) {
                androidx.compose.material3.Text(com.tbm.iptv.L("החלף פרופיל"), color = androidx.compose.ui.graphics.Color.White)
            }
        }
    }
}

/** התראה כשמנוי הספק עומד לפוג (7 ימים ומטה), פעם ביום */
@Composable
private fun ExpiryDialog() {
    val ver = Prefs.version.intValue
    val p = remember(ver) { Prefs.activePlaylist() } ?: return
    val days = remember(ver, p.id) { com.tbm.iptv.data.Expiry.daysLeft(p) } ?: return
    val today = remember { java.text.SimpleDateFormat("yyyyMMdd", java.util.Locale.US).format(java.util.Date()) }
    var shown by remember(p.id) { mutableStateOf(Prefs.str("exp_warn_${p.id}") == today) }
    if (shown || days > 7 || Prefs.isKids) return
    val date = java.text.SimpleDateFormat("dd/MM/yyyy", java.util.Locale.getDefault()).format(java.util.Date((Prefs.str("exp_${p.id}").toLongOrNull() ?: 0L) * 1000))
    androidx.compose.material3.AlertDialog(
        onDismissRequest = { Prefs.setStrQuiet("exp_warn_${p.id}", today); shown = true },
        title = { androidx.compose.material3.Text(if (days < 0) com.tbm.iptv.L("⚠️ המנוי פג תוקף") else com.tbm.iptv.L("⚠️ המנוי עומד לפוג")) },
        text = { androidx.compose.material3.Text(
            if (days < 0) com.tbm.iptv.L("המנוי של \"{0}\" פג ב-{1}. פנה לספק לחידוש.", p.name, date)
            else if (days == 0) com.tbm.iptv.L("המנוי של \"{0}\" פג היום ({1}). כדאי לחדש מול הספק.", p.name, date)
            else com.tbm.iptv.L("המנוי של \"{0}\" יפוג בעוד {1} ימים ({2}). כדאי לחדש מול הספק. תזכורת נוספת מחר.", p.name, days, date)) },
        confirmButton = { com.tbm.iptv.ui.TvButton(onClick = { Prefs.setStrQuiet("exp_warn_${p.id}", today); shown = true }) {
            androidx.compose.material3.Text(com.tbm.iptv.L("הבנתי")) } },
    )
}

/** חלון עדכון – רק כשהעדכון האוטומטי לא הצליח לבד או כשהעדכון האוטומטי כבוי */
@Composable
private fun UpdateDialog() {
    val u = com.tbm.iptv.data.Updater
    val info = u.available ?: return
    if (u.dismissed || (u.auto && !u.needsTap && u.progress < 0f)) return   // באוטומטי: מופיע רק בזמן הורדה/התקנה, לא בכל בדיקה
    val ctx = androidx.compose.ui.platform.LocalContext.current
    androidx.compose.material3.AlertDialog(
        onDismissRequest = { if (!u.busy) u.dismissed = true },
        title = { androidx.compose.material3.Text(
            if (u.progress >= 0f) com.tbm.iptv.L("מעדכן לגרסה {0}…", info.name) else com.tbm.iptv.L("גרסה {0} זמינה", info.name)) },
        text = {
            androidx.compose.foundation.layout.Column {
                if (u.progress >= 0f) androidx.compose.material3.LinearProgressIndicator(progress = { u.progress }, modifier = Modifier.fillMaxWidth())
                if (u.status.isNotBlank()) androidx.compose.material3.Text(u.status, fontSize = 13.sp)
            }
        },
        confirmButton = { com.tbm.iptv.ui.TvTextButton(enabled = !u.busy, onClick = { u.needsTap = false; u.downloadAndInstall(ctx) }) {
            androidx.compose.material3.Text(com.tbm.iptv.L("עדכן")) } },
        dismissButton = { com.tbm.iptv.ui.TvTextButton(enabled = !u.busy, onClick = { u.dismissed = true }) {
            androidx.compose.material3.Text(com.tbm.iptv.L("אחר כך")) } },
    )
}

@Composable
fun AppRoot() {
    if (com.tbm.iptv.data.Devices.blocked && !com.tbm.iptv.data.Devices.isAdmin) { BlockedScreen(); return }
    val stack = remember {
        mutableStateListOf<Screen>(
            when {
                Prefs.activePlaylist() == null -> Screen.Playlists
                Prefs.profiles().size > 1 && Prefs.bool("profile_picker", true) -> Screen.Profiles
                else -> Screen.Home
            }
        )
    }
    val updCtx = androidx.compose.ui.platform.LocalContext.current
    LaunchedEffect(Unit) {
        com.tbm.iptv.data.Updater.autoCheck(updCtx)
        if (Repo.state.value is LoadState.Idle) Prefs.activePlaylist()?.let { Repo.loadAsync(it) }
        // פעם ראשונה אחרי העדכון: מציעים להתחבר לחשבון (אפשר לדלג)
        if (!com.tbm.iptv.data.Cloud.signedInNow() && Prefs.str("cloud_prompted").isBlank() && Prefs.activePlaylist() != null && !Prefs.isKids) {
            Prefs.setStrQuiet("cloud_prompted", "1")
            stack.add(Screen.Account)
        }
    }
    val nav: (Screen) -> Unit = { s ->
        // כל מסך עריכה / הגדרות / חשבון דורש קוד הורים בפרופיל ילדים
        val needsPin = (s is Screen.Settings || s is Screen.Playlists || s is Screen.Groups ||
            s is Screen.KidsContent || s is Screen.Account) && (Prefs.settingsLock || Prefs.isKids)
        if (needsPin) Parental.requireAlways(L("כניסה להגדרות")) { stack.add(s) } else stack.add(s)
    }
    // שומר את מצב כל מסך במחסנית (גלילה, קטגוריה נבחרת…) – חזרה אחורה מחזירה לאותו מקום בדיוק
    val saver = androidx.compose.runtime.saveable.rememberSaveableStateHolder()
    fun keyAt(i: Int) = "scr$i:" + stack[i].hashCode()
    val back: () -> Unit = {
        if (stack.size > 1) { saver.removeState(keyAt(stack.lastIndex)); stack.removeAt(stack.lastIndex) }
    }
    val goHome: () -> Unit = { stack.indices.forEach { saver.removeState(keyAt(it)) }; stack.clear(); stack.add(Screen.Home) }

    BackHandler(enabled = stack.size > 1) { back() }

    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background).systemBarsPadding()) {
        val top = stack.last()
        saver.SaveableStateProvider(keyAt(stack.lastIndex)) { when (top) {
            Screen.Home -> HomeScreen(nav)
            Screen.Playlists -> PlaylistsScreen(onDone = goHome, onBack = if (stack.size > 1) back else null)
            Screen.Profiles -> ProfilesScreen(onDone = goHome, onManage = { stack.add(Screen.Settings("parental")) })
            is Screen.Settings -> SettingsScreen(top.page, nav, back)
            is Screen.Groups -> ManageGroupsScreen(top.kind, back) { pid -> nav(Screen.KidsContent(pid)) }
            is Screen.Series -> SeriesScreen(top.item, back) { nav(Screen.Series(it)) }
            is Screen.Movie -> MovieScreen(top.item, back) { nav(Screen.Movie(it)) }
            Screen.Account -> AccountScreen(back)
            is Screen.KidsContent -> KidsContentScreen(top.profileId, back)
        } }
        if (PlayerHolder.miniActive) DraggableMini()
        KidsBedtime { stack.clear(); stack.add(Screen.Profiles) }
        PinDialog()
        ExpiryDialog()
        UpdateDialog()
        WhatsNewDialog()
        CrashReport()
    }
}

/** In-App PiP – חלון צף שממשיך לנגן בזמן דפדוף */
@Composable
private fun DraggableMini() {
    Ltr {
        androidx.compose.foundation.layout.BoxWithConstraints(Modifier.fillMaxSize()) {
            val density = androidx.compose.ui.platform.LocalDensity.current
            var big by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(Prefs.str("mini_big") == "1") }
            val w = if (big) 340.dp else 260.dp
            val h = w * 9f / 16f
            val maxX = with(density) { (maxWidth - w - 24.dp).toPx() }.coerceAtLeast(0f)
            val maxY = with(density) { (maxHeight - h - 24.dp).toPx() }.coerceAtLeast(0f)
            val saved = Prefs.str("mini_pos", "1,0.8").split(",").mapNotNull { it.toFloatOrNull() }
            var x by androidx.compose.runtime.remember(maxX) { androidx.compose.runtime.mutableFloatStateOf((saved.getOrNull(0) ?: 1f) * maxX) }
            var y by androidx.compose.runtime.remember(maxY) { androidx.compose.runtime.mutableFloatStateOf((saved.getOrNull(1) ?: 0.8f) * maxY) }
            MiniPlayer(
                Modifier.offset { androidx.compose.ui.unit.IntOffset(x.toInt(), y.toInt()) }
                    .pointerInput(maxX, maxY) {
                        detectDragGestures(onDragEnd = {
                            // נצמד לצד הקרוב (כמו ביוטיוב)
                            x = if (x < maxX / 2) 0f else maxX
                            Prefs.setStrQuiet("mini_pos", "${if (maxX > 0) x / maxX else 1f},${if (maxY > 0) y / maxY else 0.8f}")
                        }) { ch, d ->
                            ch.consume()
                            x = (x + d.x).coerceIn(0f, maxX)
                            y = (y + d.y).coerceIn(0f, maxY)
                        }
                    },
                w, h,
            ) { big = !big; Prefs.setStrQuiet("mini_big", if (big) "1" else "0") }
        }
    }
}

@Composable
private fun MiniPlayer(modifier: Modifier, w: androidx.compose.ui.unit.Dp, h: androidx.compose.ui.unit.Dp, onToggleSize: () -> Unit) {
    val ctx = LocalContext.current
    val p = PlayerHolder.current() ?: return
    var playing by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(p.isPlaying) }
    var showCtl by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(true) }
    LaunchedEffect(Unit) { while (true) { playing = p.isPlaying; kotlinx.coroutines.delay(400) } }
    LaunchedEffect(showCtl) { if (showCtl) { kotlinx.coroutines.delay(4000); showCtl = false } }
    val item = com.tbm.iptv.data.Repo.queue.getOrNull(com.tbm.iptv.data.Repo.queueIndex)
    val live = item?.kind == com.tbm.iptv.data.Kind.LIVE
    fun go(d: Int) {
        val q = com.tbm.iptv.data.Repo.queue
        val i = com.tbm.iptv.data.Repo.queueIndex + d
        if (i !in q.indices) return
        com.tbm.iptv.data.Repo.queueIndex = i
        PlayerHolder.miniTitle = q[i].title
        p.setMediaItem(com.tbm.iptv.player.PlayerFactory.mediaItem(q[i].url, q[i].title)); p.prepare(); p.play()
        if (q[i].kind == com.tbm.iptv.data.Kind.LIVE) Prefs.addRecentChannel(q[i].key)
    }
    Box(
        modifier.padding(12.dp).size(w, h).clip(RoundedCornerShape(12.dp))
            .border(2.dp, MaterialTheme.colorScheme.primary, RoundedCornerShape(12.dp))
            .background(Color.Black)
            .clickable { showCtl = !showCtl },
    ) {
        AndroidView(
            factory = { PlayerView(it).apply { useController = false; player = p } },
            update = { it.player = p },
            modifier = Modifier.fillMaxSize(),
        )
        if (showCtl) {
            Box(Modifier.fillMaxSize().background(Color(0x77000000))) {
                IconButton(onClick = { Launcher.resumeMini(ctx) }, modifier = Modifier.align(Alignment.TopStart).size(36.dp)) {
                    Icon(Icons.Filled.OpenInFull, L("הגדל"), tint = Color.White)
                }
                IconButton(onClick = { PlayerHolder.release() }, modifier = Modifier.align(Alignment.TopEnd).size(36.dp)) {
                    Icon(Icons.Filled.Close, L("סגור"), tint = Color.White)
                }
                Ltr { androidx.compose.foundation.layout.Row(Modifier.align(Alignment.Center), verticalAlignment = Alignment.CenterVertically) {
                    IconButton(onClick = { showCtl = true; if (live) go(-1) else p.seekTo((p.currentPosition - 10_000).coerceAtLeast(0)) }) {
                        Icon(if (live) Icons.Filled.SkipPrevious else Icons.Filled.Replay10, null, tint = Color.White)
                    }
                    IconButton(onClick = { showCtl = true; if (p.isPlaying) p.pause() else p.play() }, modifier = Modifier.size(52.dp)) {
                        Icon(if (playing) Icons.Filled.Pause else Icons.Filled.PlayArrow, null, tint = Color.White, modifier = Modifier.size(40.dp))
                    }
                    IconButton(onClick = { showCtl = true; if (live) go(1) else p.seekTo(p.currentPosition + 10_000) }) {
                        Icon(if (live) Icons.Filled.SkipNext else Icons.Filled.Forward10, null, tint = Color.White)
                    }
                } }
                IconButton(onClick = { showCtl = true; onToggleSize() }, modifier = Modifier.align(Alignment.BottomStart).size(34.dp)) {
                    Icon(Icons.Filled.AspectRatio, L("שנה גודל"), tint = Color.White, modifier = Modifier.size(18.dp))
                }
                androidx.compose.material3.Text(PlayerHolder.miniTitle, color = Color.White, fontSize = androidx.compose.ui.unit.TextUnit(11f, androidx.compose.ui.unit.TextUnitType.Sp),
                    maxLines = 1, modifier = Modifier.align(Alignment.BottomCenter).padding(4.dp))
            }
        }
    }
}

/** "מה חדש" – פעם אחת אחרי עדכון: מה נוסף/השתפר/תוקן מאז הגרסה הקודמת שהייתה מותקנת */
@Composable
private fun WhatsNewDialog() {
    val ctx = LocalContext.current
    val cur = androidx.compose.runtime.remember { com.tbm.iptv.appVersion(ctx).substringBefore(' ').trim() }
    var vers by androidx.compose.runtime.remember {
        val seen = Prefs.str("seen_ver")
        Prefs.setStrQuiet("seen_ver", cur)
        val all = com.tbm.iptv.data.Changelog.all
        // התקנה חדשה (לא ראה גרסה קודמת) – לא מציגים
        val idx = all.indexOfFirst { it.name == seen }
        androidx.compose.runtime.mutableStateOf(if (seen.isBlank() || seen == cur) emptyList() else if (idx < 0) all.take(5) else all.take(idx))
    }
    if (vers.isEmpty()) return
    androidx.compose.ui.window.Dialog(onDismissRequest = { vers = emptyList() }) {
        androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.RoundedCornerShape(16.dp), color = androidx.compose.material3.MaterialTheme.colorScheme.surface) {
            Column(Modifier.padding(18.dp).widthIn(max = 520.dp)) {
                androidx.compose.material3.Text(L("מה חדש ב-TBM Player"), fontWeight = androidx.compose.ui.text.font.FontWeight.Bold,
                    fontSize = androidx.compose.ui.unit.TextUnit(20f, androidx.compose.ui.unit.TextUnitType.Sp))
                Column(Modifier.heightIn(max = 380.dp).verticalScroll(androidx.compose.foundation.rememberScrollState()).padding(vertical = 10.dp)) {
                    vers.forEach { v ->
                        androidx.compose.material3.Text(L("גרסה {0}", v.name), fontWeight = androidx.compose.ui.text.font.FontWeight.Bold,
                            color = androidx.compose.material3.MaterialTheme.colorScheme.primary, modifier = Modifier.padding(top = 8.dp))
                        v.items.forEach { androidx.compose.material3.Text(it, modifier = Modifier.padding(start = 6.dp, top = 2.dp)) }
                    }
                }
                val fr = androidx.compose.runtime.remember { androidx.compose.ui.focus.FocusRequester() }
                androidx.compose.material3.Button(onClick = { vers = emptyList() }, modifier = Modifier.align(Alignment.End).focusRequester(fr)) {
                    androidx.compose.material3.Text(L("הבנתי"))
                }
                androidx.compose.runtime.LaunchedEffect(Unit) { runCatching { fr.requestFocus() } }
            }
        }
    }
}

/** דוח קריסה מהפעם הקודמת – אפשר להעתיק ולשלוח */
@Composable
private fun CrashReport() {
    val ctx = LocalContext.current
    var text by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(com.tbm.iptv.CrashLog.read()) }
    val t = text ?: return
    // חלון פשוט ברוחב קבוע (AlertDialog מודד את כל הטקסט כמה פעמים – בסטרימר זה לבד תקע את המסך)
    androidx.compose.ui.window.Dialog(onDismissRequest = { com.tbm.iptv.CrashLog.clear(); text = null }) {
        androidx.compose.material3.Surface(shape = androidx.compose.foundation.shape.RoundedCornerShape(16.dp),
            color = androidx.compose.material3.MaterialTheme.colorScheme.surface,
            modifier = Modifier.width(560.dp)) {
            androidx.compose.foundation.layout.Column(Modifier.padding(20.dp)) {
                androidx.compose.material3.Text(L("האפליקציה נסגרה בפעם הקודמת"),
                    fontSize = androidx.compose.ui.unit.TextUnit(20f, androidx.compose.ui.unit.TextUnitType.Sp))
                androidx.compose.material3.Text(L("לחץ \"העתק\" ושלח את הדוח כדי שאפשר יהיה לתקן."),
                    fontSize = androidx.compose.ui.unit.TextUnit(13f, androidx.compose.ui.unit.TextUnitType.Sp),
                    modifier = Modifier.padding(top = 6.dp))
                androidx.compose.material3.Text(
                    t.take(1200),
                    fontSize = androidx.compose.ui.unit.TextUnit(10f, androidx.compose.ui.unit.TextUnitType.Sp),
                    style = androidx.compose.ui.text.TextStyle(textDirection = androidx.compose.ui.text.style.TextDirection.Ltr),
                    modifier = Modifier.padding(top = 8.dp).fillMaxWidth().androidx_verticalScroll(),
                )
                androidx.compose.foundation.layout.Row(Modifier.fillMaxWidth().padding(top = 8.dp),
                    horizontalArrangement = androidx.compose.foundation.layout.Arrangement.End) {
                    com.tbm.iptv.ui.TvTextButton(onClick = { com.tbm.iptv.CrashLog.clear(); text = null }) {
                        androidx.compose.material3.Text(L("סגור"))
                    }
                    com.tbm.iptv.ui.TvTextButton(onClick = {
                        val cm = ctx.getSystemService(android.content.Context.CLIPBOARD_SERVICE) as android.content.ClipboardManager
                        cm.setPrimaryClip(android.content.ClipData.newPlainText("TBM crash", t))
                        android.widget.Toast.makeText(ctx, L("הועתק"), android.widget.Toast.LENGTH_SHORT).show()
                    }) { androidx.compose.material3.Text(L("העתק")) }
                }
            }
        }
    }
}

@Composable
private fun Modifier.androidx_verticalScroll(): Modifier =
    this.heightIn(max = 260.dp).verticalScroll(rememberScrollState())

/** מכשיר שהמנהל חסם */
@Composable
private fun BlockedScreen() {
    val ctx = androidx.compose.ui.platform.LocalContext.current
    androidx.compose.foundation.layout.Box(androidx.compose.ui.Modifier.fillMaxSize().background(androidx.compose.ui.graphics.Color.Black),
        contentAlignment = androidx.compose.ui.Alignment.Center) {
        androidx.compose.foundation.layout.Column(horizontalAlignment = androidx.compose.ui.Alignment.CenterHorizontally,
            modifier = androidx.compose.ui.Modifier.padding(32.dp)) {
            androidx.compose.material3.Text("⛔", fontSize = 56.sp)
            androidx.compose.material3.Text(L("האפליקציה לא מורשית במכשיר הזה"), color = androidx.compose.ui.graphics.Color.White,
                fontSize = 22.sp, fontWeight = androidx.compose.ui.text.font.FontWeight.Bold,
                textAlign = androidx.compose.ui.text.style.TextAlign.Center)
            androidx.compose.material3.Text(L("מזהה מכשיר: {0}", com.tbm.iptv.data.Devices.id(ctx)),
                color = androidx.compose.ui.graphics.Color.Gray, fontSize = 13.sp,
                modifier = androidx.compose.ui.Modifier.padding(top = 10.dp))
        }
    }
}
