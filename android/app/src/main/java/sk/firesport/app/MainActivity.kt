package sk.firesport.app

import android.annotation.SuppressLint
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.View
import android.view.ViewGroup
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.content.res.AppCompatResources
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.bottomnavigation.BottomNavigationView
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.progressindicator.LinearProgressIndicator
import com.google.android.material.textfield.TextInputEditText
import com.google.android.material.textfield.TextInputLayout
import org.json.JSONObject

class MainActivity : AppCompatActivity() {

    private lateinit var web: WebView
    private lateinit var swipe: SwipeRefreshLayout
    private lateinit var toolbar: MaterialToolbar
    private lateinit var progress: LinearProgressIndicator
    private lateinit var bottomNav: BottomNavigationView
    private lateinit var offline: View
    private lateinit var vault: BiometricVault
    private val prefs by lazy { getSharedPreferences("app", Context.MODE_PRIVATE) }
    private var autoBioDone = false
    private var firstLoad = true
    private var navFromCode = false

    private fun baseUrl(): String {
        var u = prefs.getString("base_url", null) ?: BuildConfig.DEFAULT_URL
        if (!u.endsWith("/")) u += "/"
        return u
    }

    private fun isOwnUrl(url: String): Boolean {
        val a = Uri.parse(url)
        val b = Uri.parse(baseUrl())
        return a.host == b.host && (a.path ?: "/").startsWith(b.path ?: "/")
    }

    private fun open(page: String) = web.loadUrl(baseUrl() + page)

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        val splash = installSplashScreen()
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)
        vault = BiometricVault(this)
        web = findViewById(R.id.web)
        swipe = findViewById(R.id.swipe)
        toolbar = findViewById(R.id.toolbar)
        progress = findViewById(R.id.progress)
        bottomNav = findViewById(R.id.bottomNav)
        offline = findViewById(R.id.offline)
        // úvodná obrazovka zostane, kým sa nenačíta prvá stránka (max. pár sekúnd)
        val started = System.currentTimeMillis()
        splash.setKeepOnScreenCondition { firstLoad && System.currentTimeMillis() - started < 4000 }

        swipe.setColorSchemeColors(0xFFC81E1E.toInt())
        swipe.setOnRefreshListener { web.reload() }
        swipe.setOnChildScrollUpCallback { _, _ -> web.scrollY > 0 }

        toolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.act_refresh -> web.reload()
                R.id.act_share -> startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).apply {
                    type = "text/plain"; putExtra(Intent.EXTRA_TEXT, web.url)
                }, "Zdieľať"))
                R.id.act_browser -> web.url?.let { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(it))) }
            }
            true
        }
        toolbar.setNavigationOnClickListener { if (web.canGoBack()) web.goBack() }

        bottomNav.setOnItemSelectedListener { item ->
            if (navFromCode) return@setOnItemSelectedListener true
            when (item.itemId) {
                R.id.nav_events -> open("index.php")
                R.id.nav_league -> open("league.php")
                R.id.nav_profile -> open("profile.php")
                R.id.nav_more -> { showMore(); return@setOnItemSelectedListener false }
            }
            true
        }
        bottomNav.setOnItemReselectedListener { item ->
            when (item.itemId) {
                R.id.nav_events -> open("index.php")
                R.id.nav_league -> open("league.php")
                R.id.nav_profile -> open("profile.php")
                R.id.nav_more -> showMore()
            }
        }

        findViewById<View>(R.id.btnRetry).setOnClickListener { offline.visibility = View.GONE; web.reload() }
        findViewById<View>(R.id.btnOfflineSettings).setOnClickListener { openSettings() }

        web.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            mediaPlaybackRequiresUserGesture = false
            userAgentString = "$userAgentString FiresportApp/${BuildConfig.VERSION_NAME}"
        }
        web.addJavascriptInterface(Bridge(), "FSAndroid")
        web.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView, p: Int) {
                progress.visibility = if (p < 100) View.VISIBLE else View.GONE
                progress.setProgressCompat(p, true)
            }

            override fun onReceivedTitle(view: WebView, title: String?) {
                toolbar.title = (title ?: "Firesport").substringBefore(" · Firesport").ifBlank { "Firesport" }
            }
        }
        web.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, req: WebResourceRequest): Boolean {
                val url = req.url.toString()
                if (isOwnUrl(url)) return false
                try { startActivity(Intent(Intent.ACTION_VIEW, req.url)) } catch (_: Exception) {}
                return true
            }

            override fun onPageStarted(view: WebView, url: String, favicon: Bitmap?) {
                offline.visibility = View.GONE
                updateChrome(url)
            }

            override fun onPageFinished(view: WebView, url: String) {
                firstLoad = false
                swipe.isRefreshing = false
                updateChrome(url)
                if (url.contains("login.php") && !autoBioDone && vault.hasToken() && vault.available()) {
                    autoBioDone = true
                    biometricLogin()
                }
            }

            override fun onReceivedError(view: WebView, req: WebResourceRequest, err: WebResourceError) {
                if (!req.isForMainFrame) return
                firstLoad = false
                swipe.isRefreshing = false
                findViewById<TextView>(R.id.offlineMsg).text = "Server ${Uri.parse(baseUrl()).host} je nedostupný.\n(${err.description})"
                offline.visibility = View.VISIBLE
            }
        }

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (offline.visibility == View.VISIBLE) { offline.visibility = View.GONE; return }
                if (web.canGoBack()) web.goBack() else finish()
            }
        })

        if (savedInstanceState != null) web.restoreState(savedInstanceState) else web.loadUrl(baseUrl())

        // tichá kontrola aktualizácie raz za 12 hodín
        val last = prefs.getLong("upd_check", 0)
        if (System.currentTimeMillis() - last > 12 * 3600 * 1000L) {
            prefs.edit().putLong("upd_check", System.currentTimeMillis()).apply()
            AppUpdater(this).check(silent = true)
        }
    }

    /** Lišta, spodné menu a celá obrazovka podľa stránky */
    private fun updateChrome(url: String) {
        val path = Uri.parse(url).lastPathSegment ?: "index.php"
        val fullscreen = path.startsWith("live.php") || path.startsWith("overlay.php")
        val auth = path.startsWith("login.php") || path.startsWith("register.php")
        toolbar.visibility = if (fullscreen || auth) View.GONE else View.VISIBLE
        bottomNav.visibility = if (fullscreen) View.GONE else View.VISIBLE
        val root = path == "index.php" || path == "league.php" || path == "profile.php" || !path.endsWith(".php")
        toolbar.navigationIcon = if (!root && web.canGoBack())
            AppCompatResources.getDrawable(this, R.drawable.ic_back)
        else null
        val id = when {
            path.startsWith("league") -> R.id.nav_league
            path.startsWith("profile") || auth -> R.id.nav_profile
            else -> R.id.nav_events
        }
        if (bottomNav.selectedItemId != id) { navFromCode = true; bottomNav.selectedItemId = id; navFromCode = false }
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

    private fun showMore() {
        val items = arrayOf("Administrácia", "Aktualizácia webu", "Nastavenia aplikácie", "Skontrolovať novú verziu aplikácie", "O aplikácii")
        MaterialAlertDialogBuilder(this)
            .setTitle("Viac")
            .setItems(items) { _, which ->
                when (which) {
                    0 -> open("admin.php?e=teams")
                    1 -> open("update.php")
                    2 -> openSettings()
                    3 -> AppUpdater(this).check(silent = false)
                    4 -> MaterialAlertDialogBuilder(this)
                        .setTitle("Firesport")
                        .setMessage("Verzia ${BuildConfig.VERSION_NAME}\nServer: ${baseUrl()}\n\nVýsledky hasičského športu – udalosti, pokusy, liga, live tabuľka.")
                        .setPositiveButton("OK", null).show()
                }
            }
            .show()
    }

    private fun openSettings() {
        val pad = (20 * resources.displayMetrics.density).toInt()
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(pad, pad / 2, pad, 0) }
        val til = TextInputLayout(this).apply { hint = "Adresa servera" }
        val input = TextInputEditText(til.context).apply { setText(baseUrl()) }
        til.addView(input)
        box.addView(til, LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT))
        val bio = TextView(this).apply {
            text = "Odtlačok prsta: " + when {
                vault.hasToken() -> "zapnutý (${vault.username()})"
                vault.available() -> "vypnutý – zapne sa po prihlásení heslom"
                else -> "zariadenie nepodporuje"
            }
            setPadding(0, pad / 2, 0, 0)
        }
        box.addView(bio)
        val b = MaterialAlertDialogBuilder(this)
            .setTitle("Nastavenia aplikácie")
            .setView(box)
            .setPositiveButton("Uložiť") { _, _ ->
                var u = input.text.toString().trim()
                if (u.isNotEmpty()) {
                    if (!u.startsWith("http")) u = "https://$u"
                    prefs.edit().putString("base_url", u).apply()
                    web.clearHistory()
                    web.loadUrl(baseUrl())
                }
            }
            .setNegativeButton("Zrušiť", null)
        if (vault.hasToken()) b.setNeutralButton("Vypnúť odtlačok") { _, _ ->
            vault.clear(); Toast.makeText(this, "Odtlačok vypnutý", Toast.LENGTH_SHORT).show()
        }
        b.show()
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
            MaterialAlertDialogBuilder(this@MainActivity)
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
