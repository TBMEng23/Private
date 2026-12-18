package com.tbm.iptv.player

import androidx.compose.ui.focus.focusRequester

import androidx.compose.foundation.shape.CircleShape

import androidx.compose.foundation.layout.offset

import androidx.compose.foundation.gestures.detectHorizontalDragGestures

import androidx.compose.ui.input.key.type

import androidx.compose.ui.input.key.key

import androidx.compose.ui.input.key.onKeyEvent

import androidx.compose.ui.focus.onFocusChanged

import androidx.compose.foundation.focusable

import com.tbm.iptv.L

import android.view.ContextThemeWrapper
import android.view.View
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.detectVerticalDragGestures
import androidx.compose.foundation.horizontalScroll
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowLeft
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.DateRange
import androidx.compose.material.icons.filled.Forward10
import androidx.compose.material.icons.filled.LiveTv
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material.icons.filled.Pause
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material.icons.filled.Replay10
import androidx.compose.material.icons.filled.ScreenRotation
import androidx.compose.material.icons.filled.Speed
import androidx.compose.material.icons.filled.Subtitles
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material.icons.filled.MusicNote
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Replay
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.PictureInPicture
import androidx.compose.material.icons.automirrored.filled.OpenInNew
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.List
import androidx.compose.material.icons.filled.AspectRatio
import androidx.compose.material.icons.filled.Bedtime
import androidx.compose.material.icons.filled.ClosedCaption
import androidx.compose.material.icons.filled.FiberManualRecord
import androidx.compose.material.icons.filled.RecordVoiceOver
import androidx.compose.material.icons.filled.SkipNext
import androidx.compose.material.icons.filled.SkipPrevious
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import com.tbm.iptv.ui.TvIconButton as IconButton
import androidx.compose.material3.MaterialTheme
import com.tbm.iptv.ui.TvOutlinedButton as OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import com.tbm.iptv.ui.TvTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.getValue
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import com.tbm.iptv.rec.RecordingService
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.media3.ui.CaptionStyleCompat
import androidx.media3.ui.PlayerView
import androidx.media3.ui.SubtitleView
import androidx.mediarouter.app.MediaRouteButton
import coil.compose.AsyncImage
import com.google.android.gms.cast.framework.CastButtonFactory
import com.tbm.iptv.data.Epg
import com.tbm.iptv.data.Prefs
import com.tbm.iptv.data.Repo
import com.tbm.iptv.subs.langLabel
import com.tbm.iptv.ui.FocusItem
import com.tbm.iptv.ui.fmtTime

/** סגנון כתוביות: גודל, מיקום, ורקע שחור לכיסוי כתוביות צרובות */
fun applySubStyle(pv: PlayerView) {
    val sv = pv.subtitleView ?: return
    sv.setApplyEmbeddedStyles(false)
    sv.setApplyEmbeddedFontSizes(false)
    sv.setFractionalTextSize(SubtitleView.DEFAULT_TEXT_SIZE_FRACTION * Prefs.subSize)
    sv.setBottomPaddingFraction(Prefs.subPos)
    val bg = Prefs.subBg
    val fg = when (Prefs.subColor) { 1 -> 0xFFFFE34D.toInt(); 2 -> 0xFF7FE7FF.toInt(); else -> android.graphics.Color.WHITE }
    val back = when (bg) { 2 -> android.graphics.Color.BLACK; 1 -> 0x99000000.toInt(); else -> android.graphics.Color.TRANSPARENT }
    sv.setStyle(
        CaptionStyleCompat(
            fg, back, if (bg == 2) android.graphics.Color.BLACK else android.graphics.Color.TRANSPARENT,
            if (bg == 0) CaptionStyleCompat.EDGE_TYPE_OUTLINE else CaptionStyleCompat.EDGE_TYPE_NONE,
            android.graphics.Color.BLACK,
            if (Prefs.subBold) android.graphics.Typeface.DEFAULT_BOLD else null,
        )
    )
}

@Composable
fun PlayerScreen(a: PlayerActivity) {
    val ui = a.ui
    val styleVer = Prefs.version.intValue
    // הסתרה אוטומטית של הפקדים (כמו נטפליקס)
    LaunchedEffect(ui.controlsVisible, ui.touchedAt, ui.showGuide, ui.showList) {
        if (ui.controlsVisible && !ui.showGuide && !ui.showList) {
            kotlinx.coroutines.delay(Prefs.osdTimeout * 1000L)
            if (a.player.isPlaying) ui.controlsVisible = false
        }
    }
    LaunchedEffect(ui.gesture) { if (ui.gesture != null) { kotlinx.coroutines.delay(900); ui.gesture = null } }

    Box(Modifier.fillMaxSize().background(Color.Black)) {
        AndroidView(
            factory = { ctx ->
                PlayerView(ctx).apply {
                    player = a.player
                    keepScreenOn = true
                    useController = false
                    a.playerView = this
                }
            },
            update = {
                it.resizeMode = ui.resize
                @Suppress("UNUSED_VARIABLE") val v = styleVer
                applySubStyle(it)
                // תרגום חי: האנגלית המובנית מוסתרת, ובמקומה מוצג התרגום
                it.subtitleView?.visibility = if (ui.mtLive) android.view.View.INVISIBLE else android.view.View.VISIBLE
            },
            modifier = Modifier.fillMaxSize(),
        )

        if (ui.mtLive && ui.mtText.isNotBlank()) {
            val bg = Prefs.subBg
            androidx.compose.foundation.layout.Column(Modifier.fillMaxSize().padding(horizontal = 24.dp),
                horizontalAlignment = Alignment.CenterHorizontally) {
                androidx.compose.foundation.layout.Spacer(Modifier.weight(1f))
                Text(
                    "\u202B" + ui.mtText + "\u202C",
                    color = when (Prefs.subColor) { 1 -> Color(0xFFFFE34D); 2 -> Color(0xFF7FE7FF); else -> Color.White },
                    fontSize = (20 * Prefs.subSize).sp,
                    fontWeight = if (Prefs.subBold) FontWeight.Bold else FontWeight.Normal,
                    textAlign = TextAlign.Center,
                    style = androidx.compose.ui.text.TextStyle(shadow = androidx.compose.ui.graphics.Shadow(Color.Black, blurRadius = 6f)),
                    modifier = Modifier.background(when (bg) { 2 -> Color.Black; 1 -> Color(0x99000000); else -> Color.Transparent })
                        .padding(horizontal = 6.dp, vertical = 2.dp),
                )
                androidx.compose.foundation.layout.Spacer(Modifier.fillMaxHeight(Prefs.subPos.coerceIn(0f, 0.5f)))
            }
        }

        if (!ui.pip) GestureLayer(a)

        if (ui.controlsVisible && !ui.pip) {
            if (ui.locked) LockedOverlay(a) else { Controls(a); if (!com.tbm.iptv.data.Device.isTv) SideLevelBars(a) }
        }

        if (!ui.controlsVisible && !ui.pip) {
            val recs by RecordingService.active.collectAsState()
            val url = a.liveUrl()
            if (recs.values.any { it.url == url }) Text("● REC", color = Color.White, fontWeight = FontWeight.Bold, fontSize = 12.sp,
                modifier = Modifier.align(Alignment.TopStart).padding(16.dp)
                    .background(Color(0xCCE50914), RoundedCornerShape(10.dp)).padding(horizontal = 8.dp, vertical = 3.dp))
        }
        if (ui.boosting) Text("2× ⏩", color = Color.White, fontWeight = FontWeight.Bold,
            modifier = Modifier.align(Alignment.TopCenter).padding(top = 24.dp)
                .background(Color(0x99000000), RoundedCornerShape(20.dp)).padding(horizontal = 14.dp, vertical = 6.dp))

        ui.gesture?.let {
            Text(it, color = Color.White, fontSize = 22.sp, fontWeight = FontWeight.Bold,
                modifier = Modifier.align(Alignment.Center).background(Color(0x99000000), RoundedCornerShape(14.dp))
                    .padding(horizontal = 18.dp, vertical = 10.dp))
        }

        if (!ui.pip) NetflixExtras(a, Modifier.align(Alignment.BottomEnd))

        if (ui.casting) Text(
            L("משדר לטלוויזיה (Chromecast)"), color = Color.White,
            modifier = Modifier.align(Alignment.Center).background(Color(0xAA000000), RoundedCornerShape(10.dp)).padding(16.dp),
        )

        // חיבור מחדש אוטומטי: רק סימן רענון קטן, בלי טקסט ומספרי ניסיונות (כמו בכל אפליקציה)
        if (ui.error != null && !ui.errorActions) {
            Box(Modifier.align(Alignment.Center).size(64.dp).background(Color(0x99000000), CircleShape), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(Modifier.size(44.dp), color = Color.White, strokeWidth = 3.dp)
                Icon(Icons.Filled.Refresh, null, tint = Color.White, modifier = Modifier.size(22.dp))
            }
        } else if (ui.buffering && !ui.errorActions && !ui.controlsVisible) {
            // טעינה רגילה – סימן טעינה (לא מסך שחור ריק)
            CircularProgressIndicator(Modifier.align(Alignment.Center).size(52.dp), color = Color.White, strokeWidth = 3.dp)
        }
        // טעינה ארוכה בהתחלה – שורת מידע קטנה בתחתית (מה הנגן מחכה לו)
        ui.diag?.let {
            Text(it, color = Color.White, fontSize = 13.sp, textAlign = TextAlign.Center,
                modifier = Modifier.align(Alignment.BottomCenter).padding(bottom = 28.dp, start = 24.dp, end = 24.dp)
                    .background(Color(0xAA000000), RoundedCornerShape(8.dp)).padding(horizontal = 12.dp, vertical = 6.dp))
        }
        if (ui.errorActions) ui.error?.let {
            Column(
                Modifier.align(Alignment.Center).background(Color(0xDD000000), RoundedCornerShape(12.dp)).padding(16.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Text(it, color = Color.White, textAlign = TextAlign.Center)
                if (ui.errorActions) Row(Modifier.padding(top = 12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    com.tbm.iptv.ui.TvButton(onClick = { a.retryNow() }) { Text(L("🔄 נסה שוב")) }
                    if (!ui.isLive) OutlinedButton(onClick = { a.restartFromBeginning() }) { Text(L("⏮ מההתחלה"), color = Color.White) }
                    OutlinedButton(onClick = { a.openExternal() }) { Text(L("נגן חיצוני"), color = Color.White) }
                    if (ui.hasNext) OutlinedButton(onClick = { ui.error = null; a.next() }) { Text(L("הבא ⏭"), color = Color.White) }
                }
            }
        }

        if (ui.zapDigits.isNotEmpty()) Text(
            ui.zapDigits, color = Color.White, fontSize = 48.sp, fontWeight = FontWeight.Bold,
            modifier = Modifier.align(Alignment.TopEnd).padding(24.dp)
                .background(Color(0xAA000000), RoundedCornerShape(10.dp)).padding(horizontal = 18.dp, vertical = 6.dp),
        )

        ui.message?.let {
            Text(
                it, color = Color.White, fontSize = 14.sp,
                modifier = Modifier.align(Alignment.BottomCenter).padding(bottom = 110.dp)
                    .background(Color(0xCC1C263C), RoundedCornerShape(20.dp))
                    .padding(horizontal = 16.dp, vertical = 8.dp),
            )
        }

        if (ui.showList && !ui.pip) ChannelOverlay(a, Modifier.align(Alignment.CenterStart))
        if (ui.showGuide && !ui.pip) ChannelGuidePanel(a, Modifier.align(Alignment.CenterEnd))
        if (ui.showSubs) SubtitleDialog(a)
        if (ui.options != null) OptionsSheet(a)
        if (ui.showRecord) RecordDialog(a)
        if (ui.stillWatching) androidx.compose.material3.AlertDialog(
            onDismissRequest = { },
            title = { Text(L("עדיין צופה?")) },
            text = { Text(L("ניגנו 3 פרקים ברצף. להמשיך לפרק הבא?")) },
            confirmButton = { TextButton(onClick = { a.continueWatching() }) { Text(L("המשך לצפות")) } },
            dismissButton = { TextButton(onClick = { ui.stillWatching = false; a.exit() }) { Text(L("יציאה")) } },
        )
        ui.mtEmbOffer?.let { en ->
            androidx.compose.material3.AlertDialog(
                onDismissRequest = { ui.mtEmbOffer = null },
                title = { Text(L("לא נמצאה כתובית בעברית")) },
                text = { Text(L("לתרגם אוטומטית את הכתובית האנגלית לעברית? (תרגום מכונה, מוצג מימין לשמאל)")) },
                confirmButton = { TextButton(onClick = { a.startLiveMt(en) }) { Text(L("תרגם לעברית")) } },
                dismissButton = {
                    Row {
                        TextButton(onClick = { ui.mtEmbOffer = null; a.selectEmbedded(en) }) { Text(L("אנגלית")) }
                        TextButton(onClick = { ui.mtEmbOffer = null }) { Text(L("בלי כתוביות")) }
                    }
                },
            )
        }
        ui.mtOffer?.let { offer ->
            androidx.compose.material3.AlertDialog(
                onDismissRequest = { ui.mtOffer = null },
                title = { Text(L("לא נמצאה כתובית בעברית")) },
                text = { Text(L("לתרגם אוטומטית את הכתובית האנגלית לעברית? (תרגום מכונה, מוצג מימין לשמאל)")) },
                confirmButton = { TextButton(onClick = { ui.mtOffer = null; a.applySubtitle(offer) }) { Text(L("תרגם לעברית")) } },
                dismissButton = {
                    Row {
                        TextButton(onClick = { a.applyEnglishInstead() }) { Text(L("אנגלית")) }
                        TextButton(onClick = { ui.mtOffer = null }) { Text(L("בלי כתוביות")) }
                    }
                },
            )
        }
    }
}

/** ג'סטות: הקשה = פקדים, הקשה כפולה בצדדים = ±10 שנ', לחיצה ארוכה = 2×. בהירות/עוצמה – רק דרך הפסים בצדדים (SideLevelBars) */
@Composable
private fun GestureLayer(a: PlayerActivity) {
    val ui = a.ui
    var width by androidx.compose.runtime.remember { androidx.compose.runtime.mutableIntStateOf(1) }
    var height by androidx.compose.runtime.remember { androidx.compose.runtime.mutableIntStateOf(1) }
    Box(
        Modifier.fillMaxSize()
            .onSizeChanged { width = it.width; height = it.height }
            .pointerInput(ui.isLive, ui.locked) {
                detectTapGestures(
                    onTap = { a.touched(); ui.controlsVisible = !ui.controlsVisible },
                    onDoubleTap = { o ->
                        if (!ui.locked) {
                            a.touched()
                            val right = o.x > width / 2f
                            // כמו יוטיוב: צד ימין = קדימה
                            if (ui.isLive) { if (right) a.next() else a.prev() }
                            else { a.seekBy(if (right) Prefs.seekFwdSec * 1000L else -Prefs.seekBackSec * 1000L)
                                ui.gesture = if (right) "⏩ ${Prefs.seekFwdSec}" else "⏪ ${Prefs.seekBackSec}" }
                        }
                    },
                    onLongPress = { if (!ui.locked) a.boost(true) },
                    onPress = {
                        tryAwaitRelease()
                        if (ui.boosting) a.boost(false)
                    },
                )
            }
    )
}

/** פסים אנכיים לבהירות (שמאל) ועוצמה (ימין) – מופיעים רק כשהפקדים גלויים, ומגיבים רק לגרירה/נגיעה על הפס עצמו */
@Composable
private fun SideLevelBars(a: PlayerActivity) {
    var bright by androidx.compose.runtime.remember { androidx.compose.runtime.mutableFloatStateOf(a.brightnessLevel()) }
    var vol by androidx.compose.runtime.remember { androidx.compose.runtime.mutableFloatStateOf(a.volumeLevel()) }
    LaunchedEffect(Unit) { while (true) { vol = a.volumeLevel(); kotlinx.coroutines.delay(500) } }   // גם כפתורי עוצמה פיזיים
    Box(Modifier.fillMaxSize()) {
        LevelBar("🔆", bright, Modifier.align(androidx.compose.ui.AbsoluteAlignment.CenterLeft).padding(start = 12.dp)) {
            bright = it; a.setBrightnessLevel(it)
        }
        LevelBar("🔊", vol, Modifier.align(androidx.compose.ui.AbsoluteAlignment.CenterRight).padding(end = 12.dp)) {
            vol = it; a.setVolumeLevel(it)
        }
    }
}

@Composable
private fun LevelBar(icon: String, level: Float, modifier: Modifier, onChange: (Float) -> Unit) {
    val trackH = 150.dp
    Column(modifier.width(52.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        Text("${(level * 100).toInt()}%", color = Color.White, fontSize = 12.sp, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(6.dp))
        // אזור מגע רחב (52dp) סביב פס דק – הנגיעה/גרירה קובעת ערך לפי הגובה
        Box(
            Modifier.width(52.dp).height(trackH)
                .pointerInput(Unit) {
                    fun at(y: Float) = (1f - y / size.height).coerceIn(0f, 1f)
                    awaitPointerEventScope {
                        while (true) {
                            val down = awaitPointerEvent().changes.firstOrNull { it.pressed } ?: continue
                            onChange(at(down.position.y)); down.consume()
                            while (true) {
                                val ev = awaitPointerEvent(); val c = ev.changes.firstOrNull() ?: break
                                if (!c.pressed) break
                                onChange(at(c.position.y)); c.consume()
                            }
                        }
                    }
                },
            contentAlignment = Alignment.BottomCenter,
        ) {
            Box(Modifier.width(6.dp).fillMaxHeight().background(Color(0x55FFFFFF), RoundedCornerShape(3.dp)))
            Box(Modifier.width(6.dp).fillMaxHeight(level.coerceIn(0f, 1f)).background(Color.White, RoundedCornerShape(3.dp)))
        }
        Spacer(Modifier.height(6.dp))
        Text(icon, fontSize = 18.sp)
    }
}

@Composable
private fun LockedOverlay(a: PlayerActivity) {
    Box(Modifier.fillMaxSize()) {
        IconButton(
            onClick = { a.ui.locked = false; a.touched() },
            modifier = Modifier.align(Alignment.CenterStart).padding(24.dp).size(56.dp)
                .background(Color(0x99000000), androidx.compose.foundation.shape.CircleShape),
        ) { Icon(Icons.Filled.Lock, L("ביטול נעילה"), tint = Color.White) }
    }
}

/** פקדים בסגנון נטפליקס */
@Composable
private fun Controls(a: PlayerActivity) {
    val ui = a.ui
    var pos by androidx.compose.runtime.remember { androidx.compose.runtime.mutableLongStateOf(0L) }
    var dur by androidx.compose.runtime.remember { androidx.compose.runtime.mutableLongStateOf(0L) }
    var playing by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(true) }
    var dragging by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf<Float?>(null) }
    var cuFix by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    var buffered by androidx.compose.runtime.remember { androidx.compose.runtime.mutableLongStateOf(0L) }
    LaunchedEffect(Unit) {
        while (true) {
            pos = a.player.currentPosition; dur = a.player.duration.coerceAtLeast(0); playing = a.player.isPlaying
            buffered = a.player.bufferedPosition
            kotlinx.coroutines.delay(400)
        }
    }
    // בשלט: כשהפקדים נפתחים הסמן עומד על הפעל/השהה (לחיצה נוספת על האמצע = השהיה)
    val playFr = androidx.compose.runtime.remember { androidx.compose.ui.focus.FocusRequester() }
    LaunchedEffect(Unit) { if (com.tbm.iptv.data.Device.isTv) { kotlinx.coroutines.delay(80); runCatching { playFr.requestFocus() } } }
    Box(Modifier.fillMaxSize().background(Color(0x55000000))) {
        TopBar(a, Modifier.align(Alignment.TopCenter))

        // מרכז: ‹ערוץ  ⏪10  ▶  ⏩10  ערוץ›
        Box(Modifier.align(Alignment.Center)) { com.tbm.iptv.ui.Ltr { Row(verticalAlignment = Alignment.CenterVertically) {
            if (ui.isLive || ui.inCatchup) {
                if (ui.hasPrev) BigBtn(Icons.AutoMirrored.Filled.KeyboardArrowLeft, L("ערוץ קודם"), 56) { a.touched(); a.prev() }
                Spacer(Modifier.width(40.dp))
            } else {
                BigBtn(Icons.Filled.Replay10, L("{0} שניות אחורה", Prefs.seekBackSec), 48) { a.touched(); a.seekBy(-Prefs.seekBackSec * 1000L) }
                Spacer(Modifier.width(36.dp))
            }
            BigBtn(if (playing) Icons.Filled.Pause else Icons.Filled.PlayArrow, L("ניגון/השהיה"), 72, filled = true,
                modifier = Modifier.focusRequester(playFr)) {
                a.touched(); a.togglePlay()
            }
            if (ui.isLive || ui.inCatchup) {
                Spacer(Modifier.width(40.dp))
                if (ui.hasNext) BigBtn(Icons.AutoMirrored.Filled.KeyboardArrowRight, L("ערוץ הבא"), 56) { a.touched(); a.next() }
            } else {
                Spacer(Modifier.width(36.dp))
                BigBtn(Icons.Filled.Forward10, L("{0} שניות קדימה", Prefs.seekFwdSec), 48) { a.touched(); a.seekBy(Prefs.seekFwdSec * 1000L) }
            }
        } } }

        // חלון סנכרון שעות: הזזת לוח השידורים, ובארכיון גם הזזת התוכנית שנפתחת
        if (cuFix) {
            val pl = Prefs.activePlaylist()
            var cu by androidx.compose.runtime.remember { androidx.compose.runtime.mutableFloatStateOf(com.tbm.iptv.data.Catchup.offsetHours(pl)) }
            var ep by androidx.compose.runtime.remember { androidx.compose.runtime.mutableFloatStateOf(pl?.let { Prefs.str("epg_off_${it.id}", "0").toFloatOrNull() } ?: 0f) }
            fun fmtH(h: Float) = if (h == 0f) L("ללא תיקון") else (if (h > 0) "+" else "") + (if (h % 1f == 0f) h.toInt().toString() else h.toString()) + L(" שעות")
            @Composable
            fun Shifter(value: Float, onShift: (Float) -> Unit) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    com.tbm.iptv.ui.TvOutlinedButton(onClick = { onShift(-0.5f) }) { Text(L("⏪ אחורה")) }
                    Text(fmtH(value), fontSize = 18.sp, fontWeight = FontWeight.Bold, modifier = Modifier.padding(horizontal = 6.dp))
                    com.tbm.iptv.ui.TvOutlinedButton(onClick = { onShift(0.5f) }) { Text(L("קדימה ⏩")) }
                }
            }
            androidx.compose.material3.AlertDialog(
                onDismissRequest = { cuFix = false },
                title = { Text(L("סנכרון שעות")) },
                text = {
                    Column {
                        Text(L("לוח השידורים"), fontWeight = FontWeight.Bold)
                        Text(L("אם השעות בלוח לא תואמות למה שמשודר – הזז בחצי שעה כל לחיצה."), fontSize = 12.sp)
                        Shifter(ep) { d ->
                            ep += d
                            pl?.let { Prefs.setStr("epg_off_${it.id}", if (ep % 1f == 0f) ep.toInt().toString() else ep.toString()); com.tbm.iptv.data.Repo.refreshEpg() }
                        }
                        if (ui.inCatchup) {
                            Spacer(Modifier.height(14.dp))
                            Text(L("צפייה לאחור (ארכיון)"), fontWeight = FontWeight.Bold)
                            Text(L("אם התוכנית שנפתחה לא תואמת לשם שלה – הזז עד שתתאים."), fontSize = 12.sp)
                            Shifter(cu) { d -> cu += d; pl?.let { com.tbm.iptv.data.Catchup.setOffsetHours(it, cu) }; a.replayCatchup() }
                        }
                        Text(L("ההגדרות נשמרות למקור הזה."), fontSize = 11.sp, modifier = Modifier.padding(top = 10.dp))
                    }
                },
                confirmButton = { com.tbm.iptv.ui.TvTextButton(onClick = { cuFix = false }) { Text(L("סגור")) } },
                dismissButton = { com.tbm.iptv.ui.TvTextButton(onClick = {
                    ep = 0f; cu = 0f
                    pl?.let { Prefs.setStr("epg_off_${it.id}", "0"); com.tbm.iptv.data.Catchup.setOffsetHours(it, 0f); com.tbm.iptv.data.Repo.refreshEpg() }
                    if (ui.inCatchup) a.replayCatchup()
                }) { Text(L("איפוס")) } },
            )
        }

        // תחתית: פס זמן + כפתורים
        Column(
            Modifier.align(Alignment.BottomCenter).fillMaxWidth()
                .background(Brush.verticalGradient(listOf(Color.Transparent, Color(0xDD000000))))
                .padding(horizontal = 16.dp, vertical = 8.dp)
        ) {
            if (!ui.isLive && dur > 0) com.tbm.iptv.ui.Ltr {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(fmtDur(dragging?.let { (it * dur).toLong() } ?: pos), color = Color.White, fontSize = 12.sp)
                    // פס התקדמות דק כמו ביוטיוב: אדום = נצפה, אפור בהיר = נטען, כהה = עוד לא נטען; עיגול קטן שגדל בגרירה
                    YtSeekBar(
                        progress = dragging ?: (pos.toFloat() / dur).coerceIn(0f, 1f),
                        buffered = (buffered.toFloat() / dur).coerceIn(0f, 1f),
                        dragging = dragging != null,
                        onDrag = { dragging = it; a.touched() },
                        onDone = { dragging?.let { a.player.seekTo((it * dur).toLong()) }; dragging = null },
                        onKeySeek = { d -> a.touched(); a.seekBy(d) },
                        modifier = Modifier.weight(1f).padding(horizontal = 10.dp),
                    )
                    Column(horizontalAlignment = Alignment.End) {
                        Text("-" + fmtDur((dur - pos).coerceAtLeast(0)), color = Color.White, fontSize = 12.sp)
                        val ahead = ((buffered - pos) / 1000).coerceAtLeast(0)
                        Text(L("נטען {0}", if (ahead >= 60) "${ahead / 60}:%02d".format(ahead % 60) else "${ahead}s"),
                            color = Color(0xB3FFFFFF), fontSize = 10.sp)
                    }
                }
            } else if (ui.isLive) com.tbm.iptv.ui.Ltr {
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(vertical = 6.dp)) {
                    Text("● LIVE", color = Color(0xFFE50914), fontWeight = FontWeight.Bold, fontSize = 13.sp)
                    val item = ui.item
                    val now = if (item != null) Epg.nowNext(item.epgId, item.channelName).first else null
                    if (now != null && now.end > now.start) {
                        androidx.compose.material3.LinearProgressIndicator(
                            progress = { ((System.currentTimeMillis() - now.start).toFloat() / (now.end - now.start)).coerceIn(0f, 1f) },
                            color = Color(0xFFE50914), trackColor = Color(0x44FFFFFF),
                            modifier = Modifier.weight(1f).padding(horizontal = 12.dp),
                        )
                        Text(fmtTime(now.end), color = Color.White, fontSize = 12.sp)
                    }
                }
            }
            Row(
                Modifier.fillMaxWidth().horizontalScroll(androidx.compose.foundation.rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(4.dp), verticalAlignment = Alignment.CenterVertically,
            ) {
                if (ui.inCatchup) BarBtn(Icons.Filled.LiveTv, L("חזרה לשידור חי")) { a.backToLive() }
                if (ui.isLive || ui.inCatchup) {
                    BarBtn(Icons.Filled.DateRange, L("לוח שידורים")) { ui.showGuide = true }
                    BarBtn(Icons.AutoMirrored.Filled.List, L("ערוצים")) { ui.showList = true }
                }
                if (!ui.isLive) BarBtn(Icons.Filled.Speed, if (ui.speed == 1f) L("מהירות") else "${ui.speed}×") { a.touched(); a.cycleSpeed() }
                BarBtn(Icons.Filled.Subtitles, L("שמע וכתוביות")) {
                    ui.showSubs = true
                    if (!ui.isLive && ui.subResults.isEmpty() && !ui.subSearching) a.searchSubtitles(auto = false)
                }
                BarBtn(Icons.Filled.AspectRatio, L("יחס תצוגה")) { a.touched(); a.cycleResize() }
                BarBtn(Icons.Filled.ScreenRotation, if (ui.landscape) L("לאורך") else L("לרוחב")) { a.touched(); a.toggleRotate() }
                if (!ui.isLive) BarBtn(Icons.Filled.Replay, L("מההתחלה")) { a.touched(); a.restartFromBeginning() }
                // ארכיון: התוכנית שנפתחה לא תואמת לשם? מזיזים זמן
                // בשידור חי: החזרה אחורה (דרך הארכיון של הספק)
                if (ui.isLive) BarBtn(Icons.Filled.Replay10, L("אחורה")) { a.touched(); a.liveRewind(30_000) }
                if (ui.isLive || ui.inCatchup) BarBtn(Icons.Filled.Replay, L("התוכנית מההתחלה")) { a.touched(); a.startOverProgram() }
                if (ui.isLive || ui.inCatchup) BarBtn(Icons.Filled.Schedule, L("סנכרון שעות")) { a.touched(); cuFix = true }
                BarBtn(Icons.Filled.Lock, L("נעילה")) { ui.locked = true }
                if (!ui.isLive && ui.hasPrev) BarBtn(Icons.Filled.SkipPrevious, L("הפרק הקודם")) { a.prev() }
                if (!ui.isLive && ui.hasNext) BarBtn(Icons.Filled.SkipNext, L("הפרק הבא")) { a.next() }
            }
        }
    }
}

@Composable
private fun BigBtn(icon: androidx.compose.ui.graphics.vector.ImageVector, desc: String, size: Int, filled: Boolean = false,
                   modifier: Modifier = Modifier, onClick: () -> Unit) {
    IconButton(
        onClick = onClick,
        modifier = modifier.size(size.dp).then(
            if (filled) Modifier.background(Color(0x33FFFFFF), androidx.compose.foundation.shape.CircleShape) else Modifier
        ),
    ) { Icon(icon, desc, tint = Color.White, modifier = Modifier.size((size * 0.7f).dp)) }
}

@Composable
private fun BarBtn(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String, onClick: () -> Unit) {
    FocusItem(onClick = onClick) {
        Column(Modifier.padding(horizontal = 10.dp, vertical = 4.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            Icon(icon, label, tint = Color.White, modifier = Modifier.size(22.dp))
            Text(label, color = Color.White, fontSize = 10.sp, maxLines = 1)
        }
    }
}

private fun fmtDur(ms: Long): String {
    val s = ms / 1000
    return if (s >= 3600) "%d:%02d:%02d".format(s / 3600, (s / 60) % 60, s % 60) else "%d:%02d".format(s / 60, s % 60)
}

/** "דלג על פתיח" ו"הפרק הבא בעוד…" – כמו נטפליקס */
@Composable
private fun NetflixExtras(a: PlayerActivity, modifier: Modifier) {
    val ui = a.ui
    val item = ui.item ?: return
    if (item.kind != com.tbm.iptv.data.Kind.SERIES || item.isLocal) return
    var pos by androidx.compose.runtime.remember { androidx.compose.runtime.mutableLongStateOf(0L) }
    var dur by androidx.compose.runtime.remember { androidx.compose.runtime.mutableLongStateOf(0L) }
    var info by androidx.compose.runtime.remember(item.key) { androidx.compose.runtime.mutableStateOf<com.tbm.iptv.data.IntroSkip.Info?>(null) }
    var recapSkipped by androidx.compose.runtime.remember(item.key) { androidx.compose.runtime.mutableStateOf(false) }
    // הזמן שבו הכפתור עצמו קפץ – כדי לא "ללמוד" מהקפיצה של הכפתור
    var ownJumpAt by androidx.compose.runtime.remember(item.key) { androidx.compose.runtime.mutableLongStateOf(0L) }
    val series = item.seriesName; val season = item.season; val episode = item.episode
    LaunchedEffect(item.key) {
        info = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) {
            runCatching { com.tbm.iptv.data.IntroSkip.load(series, season, episode) }.getOrNull()
        }
    }
    LaunchedEffect(item.key) {
        // למידה: מזהה דילוג ידני בתחילת הפרק (כמה לחיצות חץ / גרירה ברצף) ושומר אותו לסדרה
        var last = -1L; var steady = 0
        var jStart = -1L; var jEnd = -1L; var jAt = 0L; var pending: Pair<Long, Long>? = null; var pendingSteady = 0
        while (true) {
            pos = a.player.currentPosition; dur = a.player.duration
            val now = System.currentTimeMillis()
            val playing = a.player.isPlaying
            if (last >= 0) {
                val d = pos - last
                val jump = d > 4_000 || d < -4_000
                if (jump && now - ownJumpAt > 3_000) {
                    if (jStart >= 0 && now - jAt < 3_000) jEnd = pos
                    else if (steady >= 4 && d > 0 && last in 1_000..600_000) { jStart = last; jEnd = pos } else { jStart = -1 }
                    jAt = now; pending = null; steady = 0
                } else if (!jump) {
                    if (playing) steady++
                    if (jStart >= 0 && now - jAt >= 3_000) {
                        val len = jEnd - jStart
                        pending = if (len in 20_000..200_000 && jEnd <= 900_000) jStart to jEnd else null
                        jStart = -1; pendingSteady = 0
                    }
                    val pd = pending
                    if (pd != null && playing && ++pendingSteady >= 30 && series != null) {
                        com.tbm.iptv.data.IntroSkip.learn(series, season, pd.first, pd.second)
                        val sg = com.tbm.iptv.data.IntroSkip.Seg(pd.first, pd.second)
                        if (info?.intro == null) info = info?.copy(intro = sg) ?: com.tbm.iptv.data.IntroSkip.Info(sg, null, null, false)
                        pending = null
                    }
                } else jStart = -1
            }
            last = pos
            kotlinx.coroutines.delay(500)
        }
    }
    Column(modifier.padding(end = 24.dp, bottom = 120.dp), horizontalAlignment = Alignment.End) {
        val bg = androidx.compose.material3.ButtonDefaults.outlinedButtonColors(containerColor = Color(0xCC000000))
        val recap = info?.recap
        if (recap != null && !recapSkipped && pos in (recap.start - 1_000)..(recap.end - 2_000)) {
            com.tbm.iptv.ui.TvOutlinedButton(onClick = { ownJumpAt = System.currentTimeMillis(); a.player.seekTo(recap.end); recapSkipped = true }, colors = bg) {
                Text(L("דלג על הסיכום"), color = Color.White)
            }
        }
        val intro = info?.intro
        if (intro != null && !ui.introSkipped && pos in (intro.start - 1_000).coerceAtLeast(0)..(intro.end - 2_000)) {
            com.tbm.iptv.ui.TvOutlinedButton(onClick = { ownJumpAt = System.currentTimeMillis(); a.player.seekTo(intro.end); ui.introSkipped = true }, colors = bg) {
                Text(L("דלג על הפתיח"), color = Color.White)
            }
        }
        val left = dur - pos
        val outroAt = info?.outro?.takeIf { it in 60_000 until dur }
        val showNext = ui.hasNext && dur > 120_000 && (left in 1..30_000 || (outroAt != null && pos >= outroAt && left > 0))
        // כמו נטפליקס: כשמגיעים לסוף/לכתוביות הסיום – ספירה של 10 שניות ומעבר אוטומטי לפרק הבא (אפשר לבטל)
        var shownAt by androidx.compose.runtime.remember(Repo.queueIndex) { androidx.compose.runtime.mutableStateOf(0L) }
        var cancelled by androidx.compose.runtime.remember(Repo.queueIndex) { androidx.compose.runtime.mutableStateOf(false) }
        var now by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(System.currentTimeMillis()) }
        if (showNext && !cancelled) {
            if (shownAt == 0L) shownAt = System.currentTimeMillis()
            LaunchedEffect(shownAt) { while (true) { now = System.currentTimeMillis(); kotlinx.coroutines.delay(250) } }
            val sec = (10 - (now - shownAt) / 1000).coerceAtLeast(0)
            val auto = Prefs.autoNext
            if (auto && sec == 0L && shownAt > 0L) LaunchedEffect(shownAt) { a.autoAdvance() }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                com.tbm.iptv.ui.TvOutlinedButton(onClick = { cancelled = true }, colors = bg) { Text(L("צפה עד הסוף"), color = Color.White) }
                com.tbm.iptv.ui.TvButton(
                    onClick = { a.next() },
                    colors = androidx.compose.material3.ButtonDefaults.buttonColors(containerColor = Color.White),
                ) { Text(if (auto) L("הפרק הבא בעוד {0}", sec) else L("▶ הפרק הבא"), color = Color.Black, fontWeight = FontWeight.Bold) }
            }
        } else if (!showNext) shownAt = 0L
    }
}

/** לוח שידורים של הערוץ הנוכחי בתוך הנגן – כולל צפייה לאחור */
@Composable
private fun ChannelGuidePanel(a: PlayerActivity, modifier: Modifier) {
    val ui = a.ui
    val ctx = androidx.compose.ui.platform.LocalContext.current
    val c = androidx.compose.runtime.remember(Repo.queueIndex) { a.currentChannel() }
    Epg.version.intValue
    val progs = androidx.compose.runtime.remember(c?.key, Epg.version.intValue) { if (c != null) Epg.forChannel(c) else emptyList() }
    val now = System.currentTimeMillis()
    val schedVer = com.tbm.iptv.data.Prefs.version.intValue
    val reminded = androidx.compose.runtime.remember(schedVer) {
        com.tbm.iptv.rec.Scheduler.list().filter { it.type == "remind" }.map { it.id }.toSet()
    }
    val curIdx = progs.indexOfFirst { now in it.start until it.end }.coerceAtLeast(0)
    val state = rememberLazyListState(initialFirstVisibleItemIndex = (curIdx - 2).coerceAtLeast(0))
    Surface(color = Color(0xF00B1220), modifier = modifier.fillMaxHeight().widthIn(max = 460.dp).fillMaxWidth(0.7f)) {
        Column(Modifier.padding(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(c?.name ?: "", color = Color.White, fontWeight = FontWeight.Bold, maxLines = 1)
                    Text(if (c?.hasCatchup == true) L("⏪ צפייה לאחור זמינה – {0} ימים", (c?.archiveDays ?: 1).coerceAtLeast(1)) else L("אין ארכיון לערוץ הזה"),
                        color = Color(0xFF8899AA), fontSize = 12.sp)
                }
                IconButton(onClick = { ui.showGuide = false }) { Icon(Icons.Filled.Close, L("סגור"), tint = Color.White) }
            }
            if (progs.isEmpty()) Text(L("אין מידע לוח שידורים לערוץ הזה"), color = Color(0xFF8899AA), modifier = Modifier.padding(16.dp))
            LazyColumn(state = state) {
                itemsIndexed(progs) { i, e ->
                    val day = com.tbm.iptv.ui.fmtDay(e.start)
                    val newDay = i == 0 || com.tbm.iptv.ui.fmtDay(progs[i - 1].start) != day
                    val live = now in e.start until e.end
                    val past = e.end <= now
                    val cu = c != null && com.tbm.iptv.data.Catchup.available(c, e, now)
                    Column {
                        if (newDay) {
                            Text(day, color = Color(0xFF3A9BFF), fontWeight = FontWeight.Bold, fontSize = 12.sp,
                                modifier = Modifier.padding(top = 8.dp, bottom = 2.dp))
                        }
                        FocusItem(Modifier.fillMaxWidth(), selected = live, onClick = {
                            val ch = c
                            if (ch != null) {
                                if ((past || live) && cu) a.playCatchup(ch, e)
                                else if (live) { ui.showGuide = false; if (ui.inCatchup) a.backToLive() }
                                // הספק לא סימן ארכיון – מנסים בכל זאת (ואם אין, תוצג הודעה)
                                else if (past) { a.toast(L("הספק לא סימן ארכיון לערוץ – מנסה בכל זאת…")); a.playCatchup(ch, e, force = true) }
                                else if (!past) {
                                    val rid = "r${e.start}${ch.key.hashCode()}"
                                    if (rid in reminded) {
                                        com.tbm.iptv.rec.Scheduler.cancel(ctx, rid)
                                        a.toast(L("התזכורת בוטלה: {0}", e.title))
                                    } else {
                                        com.tbm.iptv.rec.Scheduler.add(ctx, com.tbm.iptv.rec.Sched(rid, "remind",
                                            e.title, ch.url, e.start, e.end, ch.epgId, ch.name))
                                        a.toast(L("תזכורת נקבעה: {0}", e.title))
                                    }
                                }
                            }
                        }) {
                            Row(Modifier.padding(8.dp), verticalAlignment = Alignment.CenterVertically) {
                                Text(fmtTime(e.start), color = Color(0xFF8899AA), fontSize = 12.sp, modifier = Modifier.width(48.dp))
                                Column(Modifier.weight(1f)) {
                                    Text(e.title, color = if (past && !cu) Color(0xFF8899AA) else Color.White, fontSize = 14.sp,
                                        fontWeight = if (live) FontWeight.Bold else FontWeight.Normal, maxLines = 2)
                                    if (live && e.desc.isNotBlank()) Text(e.desc, color = Color(0xFF8899AA), fontSize = 11.sp, maxLines = 2)
                                }
                                val isRem = !past && !live && c?.let { "r${e.start}${it.key.hashCode()}" in reminded } == true
                                Text(
                                    when { live && cu -> "⏮"; live -> "●"; past && cu -> "▶"; !past -> "🔔"; else -> "" },
                                    color = if (live) Color(0xFFE50914) else Color.White, fontSize = 16.sp,
                                    // פעמון מלא = תזכורת פעילה (לחיצה מבטלת); חיוור = אין תזכורת
                                    modifier = if (!past && !live && !isRem) Modifier.alpha(0.3f) else Modifier,
                                )
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun TopBar(a: PlayerActivity, modifier: Modifier) {
    val ui = a.ui
    val item = ui.item
    Epg.version.intValue
    val nowNext = if (ui.isLive && item != null) Epg.nowNext(item.epgId, item.channelName) else null to null
    Row(
        modifier.fillMaxWidth()
            .background(Brush.verticalGradient(listOf(Color(0xDD000000), Color.Transparent)))
            .padding(horizontal = 8.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        IconButton(onClick = { a.exit() }) {
            Icon(Icons.AutoMirrored.Filled.ArrowBack, L("חזרה"), tint = Color.White)
        }
        Column(Modifier.weight(1f)) {
            Text(ui.title, color = Color.White, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
            nowNext.first?.let {
                Text(L("עכשיו: {0} (עד {1})", it.title, fmtTime(it.end)), color = Color(0xFFB0C4DE), fontSize = 12.sp, maxLines = 1)
            }
            nowNext.second?.let {
                Text(L("הבא: {0} {1}", fmtTime(it.start), it.title), color = Color(0xFF8899AA), fontSize = 11.sp, maxLines = 1)
            }
            ui.subLabel?.let { Text(L("כתובית: {0}", it), color = Color(0xFFB0C4DE), fontSize = 12.sp, maxLines = 1) }
        }
        if (ui.castAvailable) {
            AndroidView(
                factory = { ctx ->
                    MediaRouteButton(ContextThemeWrapper(ctx, com.tbm.iptv.R.style.AppTheme_Player)).also {
                        runCatching { CastButtonFactory.setUpMediaRouteButton(ctx.applicationContext, it) }
                    }
                },
                modifier = Modifier.size(48.dp),
            )
        }
        if ((ui.isLive || ui.fromRecording) && !Prefs.isKids) {
            val recs by RecordingService.active.collectAsState()
            val url = a.liveUrl()
            val rec = recs.values.firstOrNull { it.url == url }
            if (rec != null) {
                FocusItem(onClick = { ui.showRecord = true }) {
                    Text("● REC  ⏹", color = Color.White, fontWeight = FontWeight.Bold, fontSize = 13.sp,
                        modifier = Modifier.background(Color(0xFFE50914), RoundedCornerShape(14.dp)).padding(horizontal = 10.dp, vertical = 5.dp))
                }
            } else IconButton(onClick = { a.startRecording() }) {
                Icon(Icons.Filled.FiberManualRecord, L("הקלטה"), tint = Color(0xFFFF5252))
            }
        }
        if (!ui.isLive) IconButton(onClick = { a.toggleVoice() }) {
            Icon(Icons.Filled.RecordVoiceOver, L("קריינות AI"), tint = if (ui.voiceOn) Color(0xFFFFC94A) else Color.White)
        }
        IconButton(onClick = { a.touched(); ui.showSubs = true }) {
            Icon(Icons.Filled.Subtitles, L("שמע וכתוביות"), tint = Color.White)
        }
        IconButton(onClick = { a.touched(); a.openExternal() }) {
            Icon(Icons.AutoMirrored.Filled.OpenInNew, L("פתח בנגן חיצוני"), tint = Color.White)
        }
        IconButton(onClick = { a.touched(); ui.options = "main" }) {
            Icon(Icons.Filled.Settings, L("אפשרויות"), tint = Color.White)
        }
    }
}

private fun resizeName(m: Int) = when (m) {
    androidx.media3.ui.AspectRatioFrameLayout.RESIZE_MODE_ZOOM -> L("זום (מילוי עם חיתוך)")
    androidx.media3.ui.AspectRatioFrameLayout.RESIZE_MODE_FILL -> L("מתיחה למסך מלא")
    else -> L("מקורי")
}

/** חלון אפשרויות בסגנון MyTVOnline: שמע, כתוביות, מהירות, יחס תצוגה, טיימר שינה */
@Composable
private fun OptionsSheet(a: PlayerActivity) {
    val ui = a.ui
    val page = ui.options ?: return
    val close = { ui.options = null }
    Dialog(onDismissRequest = close, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Box(Modifier.fillMaxSize().pointerInput(Unit) { detectTapGestures { close() } }, contentAlignment = Alignment.BottomCenter) {
            Surface(
                color = Color(0xFF26272C), shape = RoundedCornerShape(topStart = 18.dp, topEnd = 18.dp),
                modifier = Modifier.widthIn(max = 520.dp).fillMaxWidth().heightIn(max = 520.dp)
                    .pointerInput(Unit) { detectTapGestures { } },
            ) {
                Column {
                    Box(Modifier.align(Alignment.CenterHorizontally).padding(top = 8.dp).size(width = 40.dp, height = 4.dp)
                        .background(Color(0xFF6A6B72), RoundedCornerShape(2.dp)))
                    Row(Modifier.fillMaxWidth().padding(horizontal = 8.dp, vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                        if (page != "main") IconButton(onClick = { ui.options = "main" }) {
                            Icon(Icons.AutoMirrored.Filled.ArrowBack, L("חזרה"), tint = Color.White)
                        } else Spacer(Modifier.width(12.dp))
                        Text(when (page) {
                            "audio" -> L("רצועת שמע"); "speed" -> L("מהירות"); "aspect" -> L("יחס תצוגה"); "sleep" -> L("טיימר שינה")
                            else -> L("אפשרויות")
                        }, color = Color.White, fontSize = 20.sp, fontWeight = FontWeight.Bold)
                    }
                    HorizontalDivider(color = Color(0x22FFFFFF))
                    LazyColumn {
                        when (page) {
                            "main" -> {
                                item {
                                    val ctx = androidx.compose.ui.platform.LocalContext.current
                                    val p = ExternalPlayer.pkg
                                    OptRow(Icons.AutoMirrored.Filled.OpenInNew, L("פתח בנגן חיצוני"),
                                        if (p.isBlank()) L("VLC / MX – בחירה") else ExternalPlayer.appName(ctx, p)) { ui.options = null; a.openExternal() }
                                }
                                item { OptRow(Icons.Filled.Refresh, L("רענן / טען מחדש"), L("אם התמונה נתקעה או יש שגיאה")) { ui.options = null; a.retryNow() } }
                                if (!ui.isLive) item { OptRow(Icons.Filled.Replay, L("נגן מההתחלה"), L("מתחיל את הפרק / הסרט מהדקה הראשונה")) { ui.options = null; a.restartFromBeginning() } }
                                val aud = ui.audio.firstOrNull { it.selected }?.name ?: ui.audio.firstOrNull()?.name ?: L("ברירת מחדל")
                                item { OptRow(Icons.Filled.MusicNote, L("רצועת שמע"), aud) { ui.options = "audio" } }
                                val sub = ui.subLabel ?: ui.embedded.firstOrNull { it.selected }?.name ?: L("כבוי")
                                item { OptRow(Icons.Filled.Subtitles, L("כתוביות"), sub) { ui.options = null; ui.showSubs = true } }
                                if (!ui.isLive) item { OptRow(Icons.Filled.Speed, L("מהירות"), if (ui.speed == 1f) L("רגילה") else "${ui.speed}×") { ui.options = "speed" } }
                                item { OptRow(Icons.Filled.AspectRatio, L("יחס תצוגה"), resizeName(ui.resize)) { ui.options = "aspect" } }
                                item { OptRow(Icons.Filled.Bedtime, L("טיימר שינה"), if (ui.sleepMin > 0) L("{0} דק׳", ui.sleepMin) else L("כבוי")) { ui.options = "sleep" } }
                                if (!ui.isLive) item { OptRow(Icons.Filled.RecordVoiceOver, L("קריינות AI"), if (ui.voiceOn) L("פעילה") else L("כבויה")) { a.toggleVoice() } }
                                item { OptRow(Icons.Filled.ScreenRotation, L("סובב מסך"), if (ui.landscape) L("לרוחב") else L("לאורך")) { a.toggleRotate() } }
                                item {
                                    val ok = a.pipAllowed()
                                    OptRow(Icons.Filled.PictureInPicture, L("חלון קטן (תמונה בתוך תמונה)"),
                                        if (ok) L("פתח עכשיו – או לחץ על כפתור הבית") else L("חסום במכשיר – לחץ כדי לאפשר")) {
                                        ui.options = null
                                        if (ok) a.enterPip() else a.openPipSettings()
                                    }
                                }
                            }
                            "audio" -> {
                                if (ui.audio.isEmpty()) item { Text(L("אין רצועות שמע נוספות"), color = Color(0xFFAAAAAA), modifier = Modifier.padding(20.dp)) }
                                items(ui.audio) { t -> OptChoice(t.name, t.selected) { a.selectAudio(t); close() } }
                            }
                            "speed" -> items(listOf(0.5f, 0.75f, 1f, 1.25f, 1.5f, 1.75f, 2f)) { s ->
                                OptChoice(if (s == 1f) L("רגילה") else "$s×", ui.speed == s) { a.setSpeed(s); close() }
                            }
                            "aspect" -> items(listOf(
                                androidx.media3.ui.AspectRatioFrameLayout.RESIZE_MODE_FIT,
                                androidx.media3.ui.AspectRatioFrameLayout.RESIZE_MODE_ZOOM,
                                androidx.media3.ui.AspectRatioFrameLayout.RESIZE_MODE_FILL,
                            )) { m -> OptChoice(resizeName(m), ui.resize == m) { a.setResize(m); close() } }
                            "sleep" -> items(listOf(0, 15, 30, 45, 60, 90, 120)) { m ->
                                OptChoice(if (m == 0) L("כבוי") else L("{0} דק׳", m), ui.sleepMin == m) { a.setSleep(m); close() }
                            }
                        }
                    }
                    Spacer(Modifier.size(12.dp))
                }
            }
        }
    }
}

@Composable
private fun OptRow(icon: androidx.compose.ui.graphics.vector.ImageVector, title: String, value: String, onClick: () -> Unit) {
    FocusItem(Modifier.fillMaxWidth(), onClick = onClick) {
        Row(Modifier.padding(horizontal = 20.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, tint = Color.White, modifier = Modifier.size(26.dp))
            Spacer(Modifier.width(18.dp))
            Column(Modifier.weight(1f)) {
                Text(title, color = Color.White, fontSize = 17.sp)
                Text(value, color = Color(0xFFA9AAB0), fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

@Composable
private fun OptChoice(label: String, selected: Boolean, onClick: () -> Unit) {
    FocusItem(Modifier.fillMaxWidth(), selected = selected, onClick = onClick) {
        Row(Modifier.padding(horizontal = 20.dp, vertical = 14.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(label, color = Color.White, fontSize = 16.sp, modifier = Modifier.weight(1f))
            if (selected) Icon(Icons.Filled.Check, null, tint = Color(0xFF3A9BFF))
        }
    }
}

/** רשימת ערוצים בתוך הנגן (כמו TiviMate) */
@Composable
private fun ChannelOverlay(a: PlayerActivity, modifier: Modifier) {
    val ui = a.ui
    val q = Repo.queue
    val state = rememberLazyListState(initialFirstVisibleItemIndex = (Repo.queueIndex - 3).coerceAtLeast(0))
    Epg.version.intValue
    Surface(
        color = Color(0xEE0B1220),
        modifier = modifier.fillMaxHeight().widthIn(max = 420.dp).fillMaxWidth(0.6f),
    ) {
        LazyColumn(state = state, modifier = Modifier.padding(6.dp)) {
            itemsIndexed(q) { i, it ->
                val now = Epg.nowNext(it.epgId, it.channelName).first
                FocusItem(
                    Modifier.fillMaxWidth().padding(vertical = 1.dp),
                    selected = i == Repo.queueIndex,
                    onClick = { ui.showList = false; a.playIndex(i) },
                ) {
                    Row(Modifier.padding(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text("${i + 1}", Modifier.width(36.dp), color = Color(0xFF8899AA), fontSize = 12.sp)
                        AsyncImage(it.logo, null, Modifier.size(40.dp, 28.dp))
                        Spacer(Modifier.width(8.dp))
                        Column(Modifier.weight(1f)) {
                            Text(it.title, color = Color.White, maxLines = 1, overflow = TextOverflow.Ellipsis, fontSize = 14.sp)
                            now?.let { e -> Text(e.title, color = Color(0xFF8899AA), maxLines = 1, fontSize = 11.sp) }
                        }
                    }
                }
            }
        }
    }
}

/** חלון הקלטה: ההקלטה כבר רצה – כאן משנים זמן סיום או עוצרים */
@Composable
private fun RecordDialog(a: PlayerActivity) {
    val ui = a.ui
    val all by RecordingService.active.collectAsState()
    val url = a.liveUrl()
    val rec = all.values.firstOrNull { it.url == url }
    var custom by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf("") }
    val item = ui.item
    val prog = if (item != null) Epg.nowNext(item.epgId, item.channelName).first else null
    Dialog(onDismissRequest = { ui.showRecord = false }) {
        Surface(shape = RoundedCornerShape(16.dp), color = MaterialTheme.colorScheme.surface) {
            Column(Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (rec == null) {
                    Text(L("אין הקלטה פעילה לערוץ הזה"), style = MaterialTheme.typography.titleMedium)
                    com.tbm.iptv.ui.TvButton(onClick = { ui.showRecord = false; a.startRecording() }, modifier = Modifier.fillMaxWidth()) {
                        Text(L("⏺ התחל להקליט"))
                    }
                } else {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text("● REC", color = Color(0xFFE50914), fontWeight = FontWeight.Bold)
                        Spacer(Modifier.width(8.dp))
                        Text(rec.title, fontWeight = FontWeight.Bold, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                    Text(L("מסתיים ב-{0} · {1} MB", fmtTime(rec.endsAt), rec.bytes / 1_000_000),
                        color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 13.sp)
                    if (ui.fromRecording) Text(L("צופה מתוך ההקלטה (חיבור אחד לספק) – אפשר להשהות"), fontSize = 12.sp,
                        color = Color(0xFF22C997))
                    com.tbm.iptv.ui.TvButton(
                        onClick = { a.stopRecording() },
                        colors = androidx.compose.material3.ButtonDefaults.buttonColors(containerColor = Color(0xFFE50914)),
                        modifier = Modifier.fillMaxWidth(),
                    ) { Text(L("⏹ עצור הקלטה ושמור"), color = Color.White) }
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedButton(onClick = { a.setRecordingEnd(rec.endsAt + 30 * 60_000L) }, modifier = Modifier.weight(1f)) { Text(L("+30 דק׳")) }
                        OutlinedButton(onClick = { a.setRecordingEnd(rec.endsAt + 60 * 60_000L) }, modifier = Modifier.weight(1f)) { Text(L("+שעה")) }
                    }
                    if (prog != null) OutlinedButton(onClick = { a.setRecordingEnd(prog.end + 5 * 60_000L) }, modifier = Modifier.fillMaxWidth()) {
                        Text(L("עד סוף \"{0}\" ({1})", prog.title, fmtTime(prog.end)), maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    OutlinedButton(onClick = { a.setRecordingEnd(System.currentTimeMillis() + 12 * 3_600_000L) }, modifier = Modifier.fillMaxWidth()) {
                        Text(L("ללא הגבלה – עד שאעצור"))
                    }
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        com.tbm.iptv.ui.OutlinedTextField(
                            custom, { v -> custom = v.filter { it.isDigit() }.take(4) }, singleLine = true,
                            label = { Text(L("עוד X דקות מעכשיו")) }, modifier = Modifier.weight(1f),
                            keyboardOptions = androidx.compose.foundation.text.KeyboardOptions(keyboardType = androidx.compose.ui.text.input.KeyboardType.Number),
                        )
                        Spacer(Modifier.width(6.dp))
                        TextButton(enabled = custom.isNotBlank(), onClick = {
                            a.setRecordingEnd(System.currentTimeMillis() + (custom.toLongOrNull() ?: 0L) * 60_000L); custom = ""
                        }) { Text(L("קבע")) }
                    }
                }
                TextButton(onClick = { ui.showRecord = false }, modifier = Modifier.align(Alignment.End)) { Text(L("סגור")) }
            }
        }
    }
}

@OptIn(androidx.compose.material3.ExperimentalMaterial3Api::class)
@Composable
private fun SubtitleDialog(a: PlayerActivity) {
    val ui = a.ui
    // הכל ברשימה אחת שנגללת: רשימת הכתוביות למעלה (מה שבוחרים הכי הרבה), חיפוש ידני ועיצוב מקופלים למטה.
    // בטלפון לרוחב החלון תופס את רוב המסך וכל התוכן נגיש בגלילה.
    var showSearch by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    var showStyle by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    Dialog(onDismissRequest = { ui.showSubs = false }, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(
            shape = RoundedCornerShape(14.dp),
            color = MaterialTheme.colorScheme.surface,
            modifier = Modifier.widthIn(max = 720.dp).fillMaxWidth(0.94f).fillMaxHeight(0.92f),
        ) {
            LazyColumn(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                item {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(L("כתוביות"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                        TextButton(onClick = { a.searchSubtitles(auto = false) }) { Text(L("חפש שוב")) }
                        TextButton(onClick = { a.disableSubtitles(); ui.showSubs = false }) { Text(L("כבה")) }
                        TextButton(onClick = { ui.showSubs = false }) { Text(L("סגור")) }
                    }
                }
                // שמע – כמו נטפליקס: שמע וכתוביות באותו חלון. תמיד מוצג (גם כשיש רק פס קול אחד – כדי לראות באיזו שפה הוא)
                item {
                    Column {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(L("שמע:"), fontSize = 12.sp, fontWeight = FontWeight.Bold)
                            Spacer(Modifier.width(6.dp))
                            if (ui.audio.isEmpty()) Text(L("לא זוהה פס קול"), fontSize = 12.sp, color = Color(0xFFAAAAAA))
                            androidx.compose.foundation.lazy.LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                items(ui.audio) { e ->
                                    com.tbm.iptv.ui.TvFilterChip(selected = e.selected, onClick = { a.selectAudio(e) },
                                        label = { Text(e.name, fontSize = 12.sp) })
                                }
                            }
                        }
                        if (ui.audio.size == 1) Text(L("בקובץ הזה יש רק פס קול אחד – אין שפה אחרת להחליף אליה. אם השפה לא נכונה, נסה מקור אחר במסך הפרטים (\"מקורות\")."),
                            fontSize = 11.sp, color = Color(0xFFAAAAAA))
                        val compat = com.tbm.iptv.data.Prefs.bool("audio_compat", false)
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(L("מצב תאימות שמע (אין קול / נתקע)"), fontSize = 12.sp, modifier = Modifier.weight(1f))
                            androidx.compose.material3.Switch(checked = compat, onCheckedChange = { a.setAudioCompat(it) })
                        }
                    }
                }
                if (ui.subLabel != null) item {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(L("סנכרון:"), fontSize = 12.sp)
                        TextButton(onClick = { a.shiftSubtitle(-500) }) { Text("−0.5") }
                        Text("%+.1f".format(ui.subOffset / 1000.0), fontSize = 12.sp)
                        TextButton(onClick = { a.shiftSubtitle(500) }) { Text("+0.5") }
                        Spacer(Modifier.weight(1f))
                        if (!ui.isLive) com.tbm.iptv.ui.TvTextButton(onClick = { a.startAutoSync(true) }, enabled = ui.syncStatus == null) {
                            Text(ui.syncStatus ?: L("🎯 לפי הקול"), fontSize = 12.sp)
                        }
                    }
                }
                if (ui.isLive) item {
                    Text(L("חיפוש כתוביות זמין לסרטים וסדרות"), fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                // ---- רשימת הכתוביות שנמצאו ----
                if (ui.subSearching) item {
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(vertical = 6.dp)) {
                        CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp)
                        Spacer(Modifier.width(10.dp))
                        Text(L("מחפש כתוביות…"), fontSize = 13.sp)
                    }
                }
                if (!ui.subSearching && ui.subResults.isEmpty() && !ui.isLive) item {
                    Text(L("לא נמצאו כתוביות"), color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 13.sp)
                }
                if (ui.subResults.isNotEmpty()) item {
                    Text(L("בחר כתובית ({0}):", ui.subResults.size), fontSize = 12.sp, fontWeight = FontWeight.Bold,
                        modifier = Modifier.padding(top = 4.dp))
                }
                items(ui.subResults) { r ->
                    FocusItem(Modifier.fillMaxWidth(), onClick = { a.applySubtitle(r); ui.showSubs = false }) {
                        Column(Modifier.padding(horizontal = 10.dp, vertical = 6.dp)) {
                            Text("${langLabel(r.lang)} · ${r.provider}", color = MaterialTheme.colorScheme.primary,
                                fontSize = 12.sp, fontWeight = FontWeight.Bold)
                            Text(r.release.ifBlank { "—" }, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        }
                    }
                }
                // כתוביות מובנות בקובץ
                if (ui.embedded.isNotEmpty()) item {
                    Text(L("כתוביות מובנות בקובץ:"), fontSize = 12.sp, fontWeight = FontWeight.Bold, modifier = Modifier.padding(top = 6.dp))
                    androidx.compose.foundation.lazy.LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        items(ui.embedded) { e ->
                            com.tbm.iptv.ui.TvFilterChip(selected = e.selected, onClick = { a.selectEmbedded(e); ui.showSubs = false },
                                label = { Text(e.name, fontSize = 12.sp) })
                        }
                    }
                }
                item { HorizontalDivider(Modifier.padding(vertical = 6.dp)) }
                // ---- חיפוש ידני ומקורות (מקופל) ----
                item {
                    com.tbm.iptv.ui.TvTextButton(onClick = { showSearch = !showSearch }) {
                        Text((if (showSearch) "▾ " else "▸ ") + L("חיפוש ידני ומקורות"), fontSize = 13.sp)
                    }
                }
                if (showSearch) item {
                    var manual by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(a.currentQueryTitle()) }
                    Column {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            com.tbm.iptv.ui.OutlinedTextField(
                                manual, { manual = it }, singleLine = true, modifier = Modifier.weight(1f),
                                label = { Text(L("שם לחיפוש (אפשר שם מקורי או tt1234567)")) },
                            )
                            Spacer(Modifier.width(6.dp))
                            com.tbm.iptv.ui.TvButton(onClick = { a.searchManual(manual) }) { Text(L("חפש")) }
                        }
                        val active = com.tbm.iptv.subs.SubtitleManager.providers.filter { it.enabled() }.map { it.name }
                        val off = com.tbm.iptv.subs.SubtitleManager.providers.filter { !it.enabled() }.map { it.name }
                        Text(L("מקורות פעילים: {0}", active.joinToString(", ")), fontSize = 11.sp,
                            color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(top = 4.dp))
                        if (off.isNotEmpty()) Text(L("לא פעילים (חסר מפתח בהגדרות ← שמע וכתוביות): {0}", off.joinToString(", ")),
                            fontSize = 11.sp, color = Color(0xFFFFB74D))
                        ui.subErrors.forEach { Text("⚠ $it", color = Color(0xFFFFB74D), fontSize = 11.sp) }
                        if (ui.subLabel != null && !ui.isLive) Row(verticalAlignment = Alignment.CenterVertically) {
                            com.tbm.iptv.ui.TvSwitch(checked = Prefs.bool("sub_autosync", true), onCheckedChange = { Prefs.setBool("sub_autosync", it) })
                            Text(L("סנכרון אוטומטי לפי הקול לכל כתובית"), fontSize = 11.sp, modifier = Modifier.padding(start = 4.dp))
                        }
                    }
                }
                // ---- עיצוב (מקופל) ----
                item {
                    com.tbm.iptv.ui.TvTextButton(onClick = { showStyle = !showStyle }) {
                        Text((if (showStyle) "▾ " else "▸ ") + L("עיצוב כתוביות"), fontSize = 13.sp)
                    }
                }
                if (showStyle) item { com.tbm.iptv.ui.SubStyleControls(compact = true) }
            }
        }
    }
}


/** פס התקדמות בסגנון YouTube: קו דק (3dp, 5dp בגרירה) ועיגול אדום קטן */
@Composable
private fun YtSeekBar(
    progress: Float, buffered: Float, dragging: Boolean,
    onDrag: (Float) -> Unit, onDone: () -> Unit, onKeySeek: (Long) -> Unit, modifier: Modifier = Modifier,
) {
    var focused by androidx.compose.runtime.remember { androidx.compose.runtime.mutableStateOf(false) }
    val active = dragging || focused
    val track = if (active) 5.dp else 3.dp
    val thumb = if (active) 16.dp else 12.dp
    val red = Color(0xFFFF0033)
    androidx.compose.foundation.layout.BoxWithConstraints(
        modifier.height(28.dp)
            .onFocusChanged { focused = it.isFocused }
            .focusable()
            .onKeyEvent { ev ->
                if (ev.type != androidx.compose.ui.input.key.KeyEventType.KeyDown) return@onKeyEvent false
                when (ev.key) {
                    androidx.compose.ui.input.key.Key.DirectionRight -> { onKeySeek(Prefs.seekFwdSec * 1000L); true }
                    androidx.compose.ui.input.key.Key.DirectionLeft -> { onKeySeek(-Prefs.seekBackSec * 1000L); true }
                    else -> false
                }
            }
            .pointerInput(Unit) {
                detectTapGestures { o -> onDrag((o.x / size.width).coerceIn(0f, 1f)); onDone() }
            }
            .pointerInput(Unit) {
                detectHorizontalDragGestures(
                    onDragStart = { o -> onDrag((o.x / size.width).coerceIn(0f, 1f)) },
                    onDragEnd = { onDone() }, onDragCancel = { onDone() },
                ) { change, _ -> change.consume(); onDrag((change.position.x / size.width).coerceIn(0f, 1f)) }
            },
        contentAlignment = Alignment.CenterStart,
    ) {
        val w = maxWidth
        Box(Modifier.fillMaxWidth().height(track).background(Color(0x40FFFFFF)))
        Box(Modifier.fillMaxWidth(buffered).height(track).background(Color(0x99FFFFFF)))
        Box(Modifier.fillMaxWidth(progress).height(track).background(red))
        Box(Modifier.offset(x = (w * progress - thumb / 2).coerceIn(0.dp, w - thumb)).size(thumb).background(red, CircleShape))
    }
}
