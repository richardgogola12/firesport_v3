package sk.firesport.app

import android.annotation.SuppressLint
import android.app.AlertDialog
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.ViewGroup
import android.webkit.JavascriptInterface
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import org.json.JSONObject

class MainActivity : AppCompatActivity() {

    private lateinit var web: WebView
    private lateinit var swipe: SwipeRefreshLayout
    private lateinit var vault: BiometricVault
    private val prefs by lazy { getSharedPreferences("app", Context.MODE_PRIVATE) }
    private var autoBioDone = false

    private fun baseUrl(): String {
        var u = prefs.getString("base_url", null) ?: BuildConfig.DEFAULT_URL
        if (!u.endsWith("/")) u += "/"
        return u
    }

    private fun isOwnUrl(url: String): Boolean {
        val a = Uri.parse(url); val b = Uri.parse(baseUrl())
        return a.host == b.host && (a.path ?: "/").startsWith(b.path ?: "/")
    }

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)
        vault = BiometricVault(this)
        web = findViewById(R.id.web)
        swipe = findViewById(R.id.swipe)
        swipe.setColorSchemeColors(0xFFB91C1C.toInt())
        swipe.setOnRefreshListener { web.reload() }
        swipe.setOnChildScrollUpCallback { _, _ -> web.scrollY > 0 }

        web.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            databaseEnabled = true
            mediaPlaybackRequiresUserGesture = false
            userAgentString = "$userAgentString FiresportApp/${BuildConfig.VERSION_NAME}"
        }
        web.addJavascriptInterface(Bridge(), "FSAndroid")
        web.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, req: WebResourceRequest): Boolean {
                val url = req.url.toString()
                if (isOwnUrl(url)) return false
                try { startActivity(Intent(Intent.ACTION_VIEW, req.url)) } catch (_: Exception) {}
                return true
            }

            override fun onPageFinished(view: WebView, url: String) {
                swipe.isRefreshing = false
                if (url.contains("login.php") && !autoBioDone && vault.hasToken() && vault.available()) {
                    autoBioDone = true
                    biometricLogin()
                }
            }

            override fun onReceivedError(view: WebView, req: WebResourceRequest, err: WebResourceError) {
                if (!req.isForMainFrame) return
                swipe.isRefreshing = false
                val html = """<html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head>
                    <body style="font-family:sans-serif;text-align:center;padding:15vh 6vw;color:#333">
                    <div style="font-size:48px">🔥</div><h2>Firesport</h2>
                    <p>Nepodarilo sa pripojiť k serveru.<br><small>${err.description}</small></p>
                    <p><button style="padding:12px 20px;font-size:16px;background:#b91c1c;color:#fff;border:0;border-radius:8px" onclick="location.href='${baseUrl()}'">Skúsiť znova</button></p>
                    <p><button style="padding:10px 16px;font-size:14px;border:1px solid #999;background:#fff;border-radius:8px" onclick="FSAndroid.openSettings()">Nastavenia aplikácie</button></p>
                    </body></html>"""
                view.loadDataWithBaseURL(baseUrl(), html, "text/html", "utf-8", null)
            }
        }

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (web.canGoBack()) web.goBack() else finish()
            }
        })

        if (savedInstanceState != null) web.restoreState(savedInstanceState)
        else web.loadUrl(baseUrl())

        // tichá kontrola aktualizácie raz za 12 hodín
        val last = prefs.getLong("upd_check", 0)
        if (System.currentTimeMillis() - last > 12 * 3600 * 1000L) {
            prefs.edit().putLong("upd_check", System.currentTimeMillis()).apply()
            AppUpdater(this).check(silent = true)
        }
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        web.saveState(outState)
    }

    private fun js(code: String) = runOnUiThread { web.evaluateJavascript(code, null) }

    private fun biometricLogin() {
        vault.load(this) { token, err ->
            if (token == null) {
                if (err.isNotBlank()) Toast.makeText(this, err, Toast.LENGTH_SHORT).show()
                return@load
            }
            val t = JSONObject.quote(token)
            js("FS.api('device_login',{device_token:$t}).then(()=>{const n=new URLSearchParams(location.search).get('next');location.href=n||'index.php'}).catch(e=>{FSAndroid.deviceLoginFailed(e.message);FS.err(e)})")
        }
    }

    private fun openSettings() {
        val pad = (16 * resources.displayMetrics.density).toInt()
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(pad, pad, pad, 0) }
        val input = EditText(this).apply { setText(baseUrl()); hint = "https://…" }
        box.addView(input, LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT))
        val bio = if (vault.hasToken()) "zapnuté (${vault.username()})" else "vypnuté – zapne sa po prihlásení heslom"
        AlertDialog.Builder(this)
            .setTitle("Nastavenia · verzia ${BuildConfig.VERSION_NAME}")
            .setMessage("Adresa servera:\n\nOdtlačok prsta: $bio")
            .setView(box)
            .setPositiveButton("Uložiť") { _, _ ->
                var u = input.text.toString().trim()
                if (u.isNotEmpty()) {
                    if (!u.startsWith("http")) u = "https://$u"
                    prefs.edit().putString("base_url", u).apply()
                    web.loadUrl(baseUrl())
                }
            }
            .setNeutralButton("Aktualizácia") { _, _ -> AppUpdater(this).check(silent = false) }
            .setNegativeButton("Vypnúť odtlačok") { _, _ -> vault.clear(); Toast.makeText(this, "Odtlačok vypnutý", Toast.LENGTH_SHORT).show() }
            .show()
    }

    inner class Bridge {
        @JavascriptInterface
        fun biometricAvailable(): Boolean = vault.available() && vault.hasToken()

        @JavascriptInterface
        fun biometricHardware(): Boolean = vault.available()

        @JavascriptInterface
        fun biometricLogin() = runOnUiThread { this@MainActivity.biometricLogin() }

        @JavascriptInterface
        fun saveDeviceToken(token: String, user: String) = runOnUiThread {
            if (!vault.available()) return@runOnUiThread
            AlertDialog.Builder(this@MainActivity)
                .setTitle("Prihlásenie odtlačkom prsta")
                .setMessage("Chceš sa nabudúce prihlasovať odtlačkom prsta?")
                .setPositiveButton("Áno") { _, _ ->
                    vault.store(this@MainActivity, token, user) { ok, err ->
                        Toast.makeText(this@MainActivity, if (ok) "Odtlačok zapnutý" else "Nepodarilo sa: $err", Toast.LENGTH_SHORT).show()
                    }
                }
                .setNegativeButton("Nie", null)
                .show()
        }

        @JavascriptInterface
        fun deviceLoginFailed(msg: String) = runOnUiThread {
            if (msg.contains("spárované")) vault.clear()
        }

        @JavascriptInterface
        fun onLogout() = runOnUiThread { autoBioDone = true }

        @JavascriptInterface
        fun deviceName(): String = "${Build.MANUFACTURER} ${Build.MODEL}"

        @JavascriptInterface
        fun appVersion(): String = BuildConfig.VERSION_NAME

        @JavascriptInterface
        fun openSettings() = runOnUiThread { this@MainActivity.openSettings() }
    }
}
