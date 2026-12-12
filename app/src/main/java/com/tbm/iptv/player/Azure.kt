package com.tbm.iptv.player

import com.tbm.iptv.data.Http
import com.tbm.iptv.data.Prefs
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File

/**
 * Microsoft Azure – קולות עבריים טבעיים (אברי = גבר, הילה = אישה), 500 אלף תווים חינם בחודש.
 * ילד / סבא / סבתא נבנים מאותם קולות עם שינוי גובה וקצב (SSML).
 */
object Azure {
    var key: String
        get() = Prefs.str("az_key", "")
        set(v) = Prefs.setStr("az_key", v.trim())
    var region: String
        get() = Prefs.str("az_region", "westeurope")
        set(v) = Prefs.setStr("az_region", v.trim().lowercase().replace(" ", ""))
    val enabled: Boolean get() = key.isNotBlank() && Prefs.str("voice_engine", "device") == "azure"

    private const val MALE = "he-IL-AvriNeural"
    private const val FEMALE = "he-IL-HilaNeural"

    /** קול + שינוי גובה (%) + שינוי קצב (%) לכל סוג דובר */
    private fun style(sp: Speaker): Triple<String, Int, Int> = when (sp) {
        Speaker.MAN -> Triple(MALE, 0, 0)
        Speaker.WOMAN -> Triple(FEMALE, 0, 0)
        Speaker.CHILD -> Triple(FEMALE, 28, 6)
        Speaker.BOY -> Triple(MALE, 38, 6)
        Speaker.OLD_MAN -> Triple(MALE, -10, -12)
        Speaker.OLD_WOMAN -> Triple(FEMALE, -7, -14)
        Speaker.NARRATOR -> Triple(MALE, 0, 0)
    }

    private fun esc(s: String) = s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\"", "&quot;").replace("'", "&apos;")

    /** מייצר WAV (24kHz מונו) לקובץ; זורק שגיאה אם נכשל */
    fun synth(text: String, sp: Speaker, out: File) {
        val (voice, pitch, rate0) = style(sp)
        val rate = (((1 + rate0 / 100.0) * Prefs.voiceRate - 1) * 100).toInt()
        val ssml = "<speak version='1.0' xml:lang='he-IL'><voice name='$voice'>" +
            "<prosody pitch='${if (pitch >= 0) "+" else ""}$pitch%' rate='${if (rate >= 0) "+" else ""}$rate%'>${esc(text)}</prosody></voice></speak>"
        val req = Request.Builder()
            .url("https://$region.tts.speech.microsoft.com/cognitiveservices/v1")
            .header("Ocp-Apim-Subscription-Key", key)
            .header("X-Microsoft-OutputFormat", "riff-24khz-16bit-mono-pcm")
            .header("User-Agent", "TBMPlayer")
            .post(ssml.toRequestBody("application/ssml+xml".toMediaType()))
            .build()
        Http.client.newCall(req).execute().use { r ->
            if (!r.isSuccessful) throw RuntimeException("Azure ${r.code}" + when (r.code) {
                401 -> " (מפתח או אזור שגויים)"
                429 -> " (יותר מדי בקשות – המסלול החינמי מוגבל. נסה שוב בעוד כמה שניות)"
                else -> "" })
            val b = r.body?.bytes() ?: throw RuntimeException("Azure: empty")
            if (b.size < 100) throw RuntimeException("Azure: empty")
            out.writeBytes(b)
        }
    }
}
