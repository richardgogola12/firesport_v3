package sk.firesport.app

import android.app.Activity
import android.app.AlertDialog
import android.app.ProgressDialog
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import android.widget.Toast
import androidx.core.content.FileProvider
import org.json.JSONObject
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import kotlin.concurrent.thread

/**
 * Autoupdate APK z GitHub Releases.
 * Release musí obsahovať asset "firesport-<versionCode>.apk".
 */
class AppUpdater(private val act: Activity) {

    data class Release(val code: Int, val name: String, val url: String, val notes: String)

    fun check(silent: Boolean) {
        thread {
            try {
                val rel = latest()
                act.runOnUiThread {
                    if (rel != null && rel.code > BuildConfig.VERSION_CODE) ask(rel)
                    else if (!silent) Toast.makeText(act, "Máš najnovšiu verziu (${BuildConfig.VERSION_NAME})", Toast.LENGTH_SHORT).show()
                }
            } catch (e: Exception) {
                if (!silent) act.runOnUiThread { Toast.makeText(act, "Kontrola aktualizácie zlyhala: ${e.message}", Toast.LENGTH_LONG).show() }
            }
        }
    }

    private fun latest(): Release? {
        val c = URL("https://api.github.com/repos/${BuildConfig.GITHUB_REPO}/releases?per_page=10").openConnection() as HttpURLConnection
        c.setRequestProperty("Accept", "application/vnd.github+json")
        c.setRequestProperty("User-Agent", "firesport-android")
        c.connectTimeout = 10000; c.readTimeout = 15000
        val body = c.inputStream.bufferedReader().readText()
        val arr = org.json.JSONArray(body)
        var best: Release? = null
        val re = Regex("""firesport-(\d+)\.apk""")
        for (i in 0 until arr.length()) {
            val r = arr.getJSONObject(i)
            if (r.optBoolean("draft") || r.optBoolean("prerelease")) continue
            val assets = r.getJSONArray("assets")
            for (j in 0 until assets.length()) {
                val a: JSONObject = assets.getJSONObject(j)
                val m = re.matchEntire(a.getString("name")) ?: continue
                val code = m.groupValues[1].toInt()
                if (best == null || code > best.code) {
                    best = Release(code, r.optString("name", r.optString("tag_name")), a.getString("browser_download_url"), r.optString("body", ""))
                }
            }
        }
        return best
    }

    private fun ask(rel: Release) {
        AlertDialog.Builder(act)
            .setTitle("Nová verzia aplikácie")
            .setMessage("${rel.name}\n\n${rel.notes.take(600)}")
            .setPositiveButton("Aktualizovať") { _, _ -> download(rel) }
            .setNegativeButton("Neskôr", null)
            .show()
    }

    @Suppress("DEPRECATION")
    private fun download(rel: Release) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && !act.packageManager.canRequestPackageInstalls()) {
            Toast.makeText(act, "Povoľ inštaláciu z tejto aplikácie a skús znova.", Toast.LENGTH_LONG).show()
            act.startActivity(Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:" + act.packageName)))
            return
        }
        val pd = ProgressDialog(act).apply {
            setMessage("Sťahujem aktualizáciu…"); setProgressStyle(ProgressDialog.STYLE_HORIZONTAL); max = 100; setCancelable(false); show()
        }
        thread {
            try {
                val dir = File(act.cacheDir, "updates").apply { mkdirs() }
                dir.listFiles()?.forEach { it.delete() }
                val out = File(dir, "firesport-${rel.code}.apk")
                var url = URL(rel.url)
                var c: HttpURLConnection
                var redirects = 0
                while (true) {
                    c = url.openConnection() as HttpURLConnection
                    c.instanceFollowRedirects = false
                    c.setRequestProperty("User-Agent", "firesport-android")
                    val code = c.responseCode
                    if (code in 300..399 && redirects++ < 5) { url = URL(c.getHeaderField("Location")); continue }
                    break
                }
                val total = c.contentLengthLong
                c.inputStream.use { inp ->
                    out.outputStream().use { o ->
                        val buf = ByteArray(64 * 1024); var n: Int; var done = 0L
                        while (inp.read(buf).also { n = it } > 0) {
                            o.write(buf, 0, n); done += n
                            if (total > 0) act.runOnUiThread { pd.progress = (done * 100 / total).toInt() }
                        }
                    }
                }
                act.runOnUiThread {
                    pd.dismiss()
                    val uri = FileProvider.getUriForFile(act, act.packageName + ".files", out)
                    act.startActivity(Intent(Intent.ACTION_VIEW).apply {
                        setDataAndType(uri, "application/vnd.android.package-archive")
                        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
                    })
                }
            } catch (e: Exception) {
                act.runOnUiThread { pd.dismiss(); Toast.makeText(act, "Sťahovanie zlyhalo: ${e.message}", Toast.LENGTH_LONG).show() }
            }
        }
    }
}
