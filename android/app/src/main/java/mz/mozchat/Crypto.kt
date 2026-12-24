package mz.mozchat

import android.content.Context
import android.content.SharedPreferences
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import java.math.BigInteger
import java.security.*
import java.security.interfaces.ECPublicKey
import java.security.spec.*
import javax.crypto.Cipher
import javax.crypto.KeyAgreement
import javax.crypto.KeyGenerator
import javax.crypto.Mac
import javax.crypto.SecretKey
import javax.crypto.SecretKeyFactory
import javax.crypto.spec.GCMParameterSpec
import javax.crypto.spec.PBEKeySpec
import javax.crypto.spec.SecretKeySpec
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject

class NoPeerKey : Exception("O destinatário ainda não activou a cifra")

// Mesma construção da versão Web: ECDH P-256 -> HKDF-SHA-256 -> AES-256-GCM (dados autenticados: número da conversa)
object Crypto {
  private lateinit var prefs: SharedPreferences
  private var priv: PrivateKey? = null
  private var rawPub: String? = null
  private val peers = HashMap<Int, ByteArray>()
  private val keys = HashMap<Int, SecretKey>()

  fun init(context: Context) { prefs = context.getSharedPreferences("mozchat-keys", Context.MODE_PRIVATE) }
  private fun b64(x: ByteArray) = Base64.encodeToString(x, Base64.NO_WRAP)
  private fun unb64(s: String) = Base64.decode(s, Base64.NO_WRAP)
  private fun random(n: Int) = ByteArray(n).also { SecureRandom().nextBytes(it) }

  private fun wrapKey(): SecretKey {
    val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
    (ks.getKey("mz-wrap", null) as? SecretKey)?.let { return it }
    val g = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
    g.init(KeyGenParameterSpec.Builder("mz-wrap", KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
      .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).setKeySize(256).build())
    return g.generateKey()
  }
  // A chave privada fica guardada cifrada com uma chave do Android Keystore
  fun load(user: Int): Boolean {
    priv = null; rawPub = null; keys.clear(); peers.clear()
    val stored = prefs.getString("k$user", null) ?: return false
    val (iv, ct) = stored.split(":").map { unb64(it) }
    val c = Cipher.getInstance("AES/GCM/NoPadding"); c.init(Cipher.DECRYPT_MODE, wrapKey(), GCMParameterSpec(128, iv))
    priv = KeyFactory.getInstance("EC").generatePrivate(PKCS8EncodedKeySpec(c.doFinal(ct)))
    rawPub = prefs.getString("p$user", null)
    return priv != null && rawPub != null
  }
  private fun store(user: Int, key: PrivateKey, pub: String) {
    val c = Cipher.getInstance("AES/GCM/NoPadding"); c.init(Cipher.ENCRYPT_MODE, wrapKey())
    val ct = c.doFinal(key.encoded)
    prefs.edit().putString("k$user", b64(c.iv) + ":" + b64(ct)).putString("p$user", pub).apply()
    priv = key; rawPub = pub; keys.clear()
  }
  private fun raw(k: ECPublicKey): String {
    fun fix(n: BigInteger): ByteArray {
      val a = n.toByteArray(); val out = ByteArray(32)
      val src = if (a.size > 32) a.copyOfRange(a.size - 32, a.size) else a
      System.arraycopy(src, 0, out, 32 - src.size, src.size); return out
    }
    return b64(byteArrayOf(4) + fix(k.w.affineX) + fix(k.w.affineY))
  }
  private val curve: ECParameterSpec by lazy {
    AlgorithmParameters.getInstance("EC").apply { init(ECGenParameterSpec("secp256r1")) }.getParameterSpec(ECParameterSpec::class.java)
  }
  private fun importPub(raw: ByteArray): PublicKey {
    val x = BigInteger(1, raw.copyOfRange(1, 33)); val y = BigInteger(1, raw.copyOfRange(33, 65))
    return KeyFactory.getInstance("EC").generatePublic(ECPublicKeySpec(ECPoint(x, y), curve))
  }

  suspend fun generate(user: Int) {
    val g = KeyPairGenerator.getInstance("EC"); g.initialize(ECGenParameterSpec("secp256r1"))
    val pair = g.generateKeyPair(); val pub = raw(pair.public as ECPublicKey)
    Api.call("keys.publish", JSONObject().put("public_key", pub)); store(user, pair.private, pub)
  }
  private fun hmac(key: ByteArray, data: ByteArray): ByteArray { val m = Mac.getInstance("HmacSHA256"); m.init(SecretKeySpec(key, "HmacSHA256")); return m.doFinal(data) }
  private suspend fun shared(peer: Int): SecretKey {
    keys[peer]?.let { return it }
    if (peer !in peers) {
      val k = JSONObject(Api.call("keys.get&user_id=$peer"))
      if (k.isNull("public_key")) throw NoPeerKey()
      peers[peer] = unb64(k.getString("public_key"))
    }
    val ka = KeyAgreement.getInstance("ECDH"); ka.init(priv ?: error("Sem chaves neste aparelho")); ka.doPhase(importPub(peers[peer]!!), true)
    val prk = hmac("mozchat-v1".toByteArray(), ka.generateSecret())
    return SecretKeySpec(hmac(prk, "dm".toByteArray() + byteArrayOf(1)), "AES").also { keys[peer] = it }
  }
  suspend fun encrypt(peer: Int, conversation: Int, text: String): String {
    val iv = random(12); val c = Cipher.getInstance("AES/GCM/NoPadding")
    c.init(Cipher.ENCRYPT_MODE, shared(peer), GCMParameterSpec(128, iv)); c.updateAAD("mozchat-conv-$conversation".toByteArray())
    return b64(iv + c.doFinal(text.toByteArray()))
  }
  suspend fun decrypt(peer: Int, conversation: Int, data: String): String = try {
    val all = unb64(data); val c = Cipher.getInstance("AES/GCM/NoPadding")
    c.init(Cipher.DECRYPT_MODE, shared(peer), GCMParameterSpec(128, all.copyOfRange(0, 12))); c.updateAAD("mozchat-conv-$conversation".toByteArray())
    String(c.doFinal(all.copyOfRange(12, all.size)))
  } catch (e: kotlinx.coroutines.CancellationException) { throw e }
  catch (e: Exception) { "🔒 Mensagem cifrada que não foi possível abrir neste aparelho" }

  // Cópia das chaves protegida por palavra-passe (compatível com a Web)
  private fun pbkdf(pass: String, salt: ByteArray): SecretKey =
    SecretKeySpec(SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(PBEKeySpec(pass.toCharArray(), salt, 600000, 256)).encoded, "AES")
  suspend fun saveBackup(pass: String) = withContext(Dispatchers.Default) {
    val salt = random(16); val iv = random(12); val c = Cipher.getInstance("AES/GCM/NoPadding")
    c.init(Cipher.ENCRYPT_MODE, pbkdf(pass, salt), GCMParameterSpec(128, iv))
    val data = c.doFinal((priv ?: error("Sem chaves neste aparelho")).encoded)
    val blob = JSONObject().put("v", 1).put("salt", b64(salt)).put("iv", b64(iv)).put("data", b64(data)).put("pub", rawPub).toString()
    Api.call("keys.backup.put", JSONObject().put("blob", blob))
  }
  suspend fun restore(user: Int, pass: String) = withContext(Dispatchers.Default) {
    val saved = JSONObject(Api.call("keys.backup.get")); if (saved.isNull("blob")) error("Não existe cópia das chaves")
    val b = JSONObject(saved.getString("blob"))
    val pkcs8 = try {
      val c = Cipher.getInstance("AES/GCM/NoPadding")
      c.init(Cipher.DECRYPT_MODE, pbkdf(pass, unb64(b.getString("salt"))), GCMParameterSpec(128, unb64(b.getString("iv")))); c.doFinal(unb64(b.getString("data")))
    } catch (e: GeneralSecurityException) { error("Palavra-passe das chaves incorrecta") }
    store(user, KeyFactory.getInstance("EC").generatePrivate(PKCS8EncodedKeySpec(pkcs8)), b.getString("pub"))
  }
}
