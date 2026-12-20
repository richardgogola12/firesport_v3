package sk.firesport.app

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyPermanentlyInvalidatedException
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_STRONG
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * Bezpečné uloženie prihlasovacieho tokenu zariadenia.
 * Token je zašifrovaný kľúčom v Android Keystore, ktorý sa dá použiť IBA po overení odtlačkom prsta.
 */
class BiometricVault(private val ctx: Context) {
    private val prefs = ctx.getSharedPreferences("vault", Context.MODE_PRIVATE)
    private val alias = "firesport_device_token"

    fun available(): Boolean =
        BiometricManager.from(ctx).canAuthenticate(BIOMETRIC_STRONG) == BiometricManager.BIOMETRIC_SUCCESS

    fun hasToken(): Boolean = prefs.contains("ct")

    fun username(): String = prefs.getString("user", "") ?: ""

    fun clear() {
        prefs.edit().clear().apply()
        try {
            KeyStore.getInstance("AndroidKeyStore").apply { load(null) }.deleteEntry(alias)
        } catch (_: Exception) {
        }
    }

    private fun key(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getKey(alias, null) as? SecretKey)?.let { return it }
        val gen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        val spec = KeyGenParameterSpec.Builder(alias, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setUserAuthenticationRequired(true)
            .setInvalidatedByBiometricEnrollment(true)
            .build()
        gen.init(spec)
        return gen.generateKey()
    }

    private fun prompt(
        activity: FragmentActivity,
        title: String,
        cipher: Cipher,
        onOk: (Cipher) -> Unit,
        onErr: (String) -> Unit
    ) {
        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle(title)
            .setSubtitle("Firesport")
            .setNegativeButtonText("Zrušiť")
            .setAllowedAuthenticators(BIOMETRIC_STRONG)
            .build()
        val bp = BiometricPrompt(activity, ContextCompat.getMainExecutor(activity),
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    result.cryptoObject?.cipher?.let(onOk) ?: onErr("Chyba šifrovania")
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                    onErr(errString.toString())
                }
            })
        bp.authenticate(info, BiometricPrompt.CryptoObject(cipher))
    }

    /** Uloží token – vyžiada odtlačok prsta */
    fun store(activity: FragmentActivity, token: String, user: String, onDone: (Boolean, String) -> Unit) {
        try {
            val cipher = Cipher.getInstance("AES/GCM/NoPadding")
            try {
                cipher.init(Cipher.ENCRYPT_MODE, key())
            } catch (e: KeyPermanentlyInvalidatedException) {
                clear(); cipher.init(Cipher.ENCRYPT_MODE, key())
            }
            prompt(activity, "Zapnúť prihlásenie odtlačkom", cipher, { c ->
                val ct = c.doFinal(token.toByteArray(Charsets.UTF_8))
                prefs.edit()
                    .putString("ct", Base64.encodeToString(ct, Base64.NO_WRAP))
                    .putString("iv", Base64.encodeToString(c.iv, Base64.NO_WRAP))
                    .putString("user", user)
                    .apply()
                onDone(true, "")
            }, { onDone(false, it) })
        } catch (e: Exception) {
            onDone(false, e.message ?: "chyba")
        }
    }

    /** Načíta token – vyžiada odtlačok prsta */
    fun load(activity: FragmentActivity, onDone: (String?, String) -> Unit) {
        val ct = prefs.getString("ct", null)
        val iv = prefs.getString("iv", null)
        if (ct == null || iv == null) {
            onDone(null, "Najprv sa prihlás heslom."); return
        }
        try {
            val cipher = Cipher.getInstance("AES/GCM/NoPadding")
            cipher.init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, Base64.decode(iv, Base64.NO_WRAP)))
            prompt(activity, "Prihlásenie odtlačkom prsta", cipher, { c ->
                onDone(String(c.doFinal(Base64.decode(ct, Base64.NO_WRAP)), Charsets.UTF_8), "")
            }, { onDone(null, it) })
        } catch (e: KeyPermanentlyInvalidatedException) {
            clear()
            onDone(null, "Odtlačky v telefóne sa zmenili – prihlás sa znova heslom.")
        } catch (e: Exception) {
            onDone(null, e.message ?: "chyba")
        }
    }
}
