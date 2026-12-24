package mz.mozchat

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.os.Build
import android.util.Base64
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.google.android.gms.auth.api.phone.SmsRetriever
import com.google.android.gms.common.api.CommonStatusCodes
import com.google.android.gms.common.api.Status
import java.security.MessageDigest
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject

data class Country(val iso: String, val name: String, val dial: String) {
  val flag: String get() = iso.map { String(Character.toChars(0x1F1E6 + (it - 'A'))) }.joinToString("")
}
val COUNTRIES = listOf(
  Country("MZ", "Moçambique", "+258"), Country("PT", "Portugal", "+351"), Country("BR", "Brasil", "+55"), Country("AO", "Angola", "+244"),
  Country("CV", "Cabo Verde", "+238"), Country("GW", "Guiné-Bissau", "+245"), Country("ST", "São Tomé e Príncipe", "+239"), Country("TL", "Timor-Leste", "+670"),
  Country("ZA", "África do Sul", "+27"), Country("ZW", "Zimbabwe", "+263"), Country("MW", "Malawi", "+265"), Country("TZ", "Tanzânia", "+255"),
  Country("ZM", "Zâmbia", "+260"), Country("SZ", "Essuatíni", "+268"), Country("LS", "Lesoto", "+266"), Country("BW", "Botswana", "+267"),
  Country("NA", "Namíbia", "+264"), Country("KE", "Quénia", "+254"), Country("UG", "Uganda", "+256"), Country("NG", "Nigéria", "+234"),
  Country("GH", "Gana", "+233"), Country("EG", "Egipto", "+20"), Country("MA", "Marrocos", "+212"), Country("ES", "Espanha", "+34"),
  Country("FR", "França", "+33"), Country("GB", "Reino Unido", "+44"), Country("DE", "Alemanha", "+49"), Country("IT", "Itália", "+39"),
  Country("NL", "Países Baixos", "+31"), Country("BE", "Bélgica", "+32"), Country("CH", "Suíça", "+41"), Country("IE", "Irlanda", "+353"),
  Country("US", "Estados Unidos", "+1"), Country("CA", "Canadá", "+1"), Country("CN", "China", "+86"), Country("IN", "Índia", "+91"),
  Country("AE", "Emirados Árabes Unidos", "+971"), Country("SA", "Arábia Saudita", "+966"), Country("JP", "Japão", "+81"), Country("AU", "Austrália", "+61"),
  Country("RU", "Rússia", "+7"), Country("TR", "Turquia", "+90")
)

// Procura um número de 6 dígitos isolado na mensagem
fun extractOtp(message: String): String? = Regex("(?<!\\d)(\\d{6})(?!\\d)").find(message)?.groupValues?.get(1)

fun validNational(dial: String, number: String): Boolean =
  if (dial == "+258") Regex("^8[2-7]\\d{7}$").matches(number) else number.length >= 6 && dial.length - 1 + number.length <= 15

// Hash que o SMS Retriever exige no fim da mensagem. Muda com a chave de assinatura (teste, release, Play).
fun appHash(context: Context): String = try {
  val name = context.packageName
  val sig = signature(context, name)
  val digest = MessageDigest.getInstance("SHA-256").digest("$name ${sig.toCharsString()}".toByteArray(Charsets.UTF_8))
  Base64.encodeToString(digest.copyOfRange(0, 9), Base64.NO_PADDING or Base64.NO_WRAP).substring(0, 11)
} catch (e: Exception) { "" }

@Suppress("DEPRECATION")
private fun signature(context: Context, name: String): android.content.pm.Signature {
  val pm = context.packageManager
  return if (Build.VERSION.SDK_INT >= 28) pm.getPackageInfo(name, PackageManager.GET_SIGNING_CERTIFICATES).signingInfo!!.apkContentsSigners[0]
  else pm.getPackageInfo(name, PackageManager.GET_SIGNATURES).signatures!![0]
}
@Suppress("DEPRECATION")
private fun smsStatus(i: Intent): Status? = i.extras?.get(SmsRetriever.EXTRA_STATUS) as? Status
@Suppress("DEPRECATION")
private fun consentIntent(i: Intent): Intent? = i.extras?.getParcelable<Intent>(SmsRetriever.EXTRA_CONSENT_INTENT)

@Composable
fun AuthFlow(done: () -> Unit) {
  var step by remember { mutableStateOf("phone") }
  var phone by remember { mutableStateOf("") }
  var meta by remember { mutableStateOf(JSONObject()) }
  when (step) {
    "phone" -> PhoneScreen({ p, m -> phone = p; meta = m; step = "otp" }, { step = "legacy" })
    "otp" -> OtpScreen(phone, meta, { step = "phone" }, done)
    else -> Column {
      TextButton({ step = "phone" }) { Text("← Usar o número de telefone") }
      Login(done)
    }
  }
}

@Composable
fun PhoneScreen(next: (String, JSONObject) -> Unit, legacy: () -> Unit) {
  val scope = rememberCoroutineScope()
  var country by remember { mutableStateOf(COUNTRIES[0]) }
  var menu by remember { mutableStateOf(false) }
  var number by remember { mutableStateOf("") }
  var server by remember { mutableStateOf(Api.base) }
  var showServer by remember { mutableStateOf(false) }
  var busy by remember { mutableStateOf(false) }
  var error by remember { mutableStateOf("") }
  Column(
    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 8.dp),
    horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)
  ) {
    Spacer(Modifier.height(24.dp))
    Image(painterResource(R.drawable.icon), "MozChat", Modifier.size(88.dp).clip(RoundedCornerShape(20.dp)))
    Text("Introduz o teu número de telefone", style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center)
    Box(Modifier.fillMaxWidth()) {
      OutlinedButton({ menu = true }, Modifier.fillMaxWidth()) { Text("${country.flag}  ${country.name}  ${country.dial}") }
      DropdownMenu(menu, { menu = false }) {
        COUNTRIES.forEach { c -> DropdownMenuItem(text = { Text("${c.flag}  ${c.name}  ${c.dial}") }, onClick = { country = c; menu = false }) }
      }
    }
    OutlinedTextField(
      number, { number = it.filter(Char::isDigit).take(15) }, Modifier.fillMaxWidth(), singleLine = true,
      label = { Text("Número de telefone") }, prefix = { Text(country.dial + " ") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone)
    )
    if (showServer) OutlinedTextField(server, { server = it }, Modifier.fillMaxWidth(), label = { Text("Servidor") }, singleLine = true)
    Text(error, color = MaterialTheme.colorScheme.error, textAlign = TextAlign.Center)
    Button({
      val national = number.trimStart('0')
      if (!validNational(country.dial, national)) {
        error = if (country.dial == "+258") "Número inválido. Em Moçambique tem 9 dígitos e começa por 82 a 87." else "Número de telefone inválido."
      } else scope.launch {
        busy = true; error = ""
        try {
          Api.base = server.trim(); Api.token = ""
          val r = JSONObject(Api.call("otp.request", JSONObject().put("phone", country.dial + national).put("client", "android")))
          next(r.getString("phone"), r)
        } catch (e: Exception) { error = e.message ?: "Não foi possível continuar" } finally { busy = false }
      }
    }, Modifier.fillMaxWidth(), enabled = !busy && number.isNotEmpty()) { Text("Seguinte") }
    TextButton({ showServer = !showServer }) { Text("Servidor") }
    TextButton(legacy) { Text("Entrar com e-mail e palavra-passe") }
  }
}

@Composable
fun OtpScreen(phone: String, meta: JSONObject, back: () -> Unit, done: () -> Unit) {
  val context = LocalContext.current
  val scope = rememberCoroutineScope()
  val clipboard = LocalClipboardManager.current
  val focus = remember { FocusRequester() }
  var code by remember { mutableStateOf("") }
  var left by remember { mutableStateOf(meta.optInt("expires_in", 600)) }
  var wait by remember { mutableStateOf(meta.optInt("resend_in", 60)) }
  var retriever by remember { mutableStateOf(meta.optBoolean("retriever", false)) }
  var error by remember { mutableStateOf("") }
  var busy by remember { mutableStateOf(false) }

  fun submit(value: String) {
    if (busy) return
    busy = true; error = ""
    scope.launch {
      try {
        val r = JSONObject(Api.call("otp.verify", JSONObject().put("phone", phone).put("code", value).put("device", "Android")))
        Api.token = r.getString("token"); done()
      } catch (e: Exception) { error = e.message ?: "Não foi possível verificar"; code = "" } finally { busy = false }
    }
  }
  fun setCode(raw: String) {
    val digits = (extractOtp(raw) ?: raw.filter(Char::isDigit)).take(6)
    code = digits
    if (digits.length == 6) submit(digits)
  }
  val consent = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) { r ->
    r.data?.getStringExtra(SmsRetriever.EXTRA_SMS_MESSAGE)?.let { setCode(it) }
  }
  LaunchedEffect(Unit) { while (true) { delay(1000); if (left > 0) left--; if (wait > 0) wait-- } }
  LaunchedEffect(Unit) { delay(150); runCatching { focus.requestFocus() } }

  // Deteção automática do código. Não usa a permissão de ler SMS: só o SMS Retriever / SMS User Consent do Google Play Services.
  DisposableEffect(retriever, left / 240) {
    val receiver = object : BroadcastReceiver() {
      override fun onReceive(c: Context, i: Intent) {
        if (i.action != SmsRetriever.SMS_RETRIEVED_ACTION) return
        if (smsStatus(i)?.statusCode != CommonStatusCodes.SUCCESS) return
        val message = i.extras?.getString(SmsRetriever.EXTRA_SMS_MESSAGE)
        if (message != null) setCode(message) else consentIntent(i)?.let { consent.launch(it) }
      }
    }
    ContextCompat.registerReceiver(context, receiver, IntentFilter(SmsRetriever.SMS_RETRIEVED_ACTION), SmsRetriever.SEND_PERMISSION, null, ContextCompat.RECEIVER_EXPORTED)
    val client = SmsRetriever.getClient(context)
    runCatching { (if (retriever) client.startSmsRetriever() else client.startSmsUserConsent(null)).addOnFailureListener { } }
    onDispose { runCatching { context.unregisterReceiver(receiver) } }
  }

  Column(
    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 8.dp),
    horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)
  ) {
    Spacer(Modifier.height(24.dp))
    Image(painterResource(R.drawable.icon), "MozChat", Modifier.size(64.dp).clip(RoundedCornerShape(16.dp)))
    Text("Verifica o teu número", style = MaterialTheme.typography.headlineSmall)
    Text("O código será enviado por SMS. Aguarde.", textAlign = TextAlign.Center)
    Row(verticalAlignment = Alignment.CenterVertically) { Text(phone, style = MaterialTheme.typography.titleMedium); TextButton(back) { Text("Número errado?") } }
    BasicTextField(
      value = code, onValueChange = { setCode(it) }, modifier = Modifier.focusRequester(focus),
      keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword), singleLine = true,
      decorationBox = { inner ->
        Box(contentAlignment = Alignment.Center) {
          Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            repeat(6) { i ->
              Box(
                Modifier.size(44.dp, 54.dp).border(if (i == code.length) 2.dp else 1.dp, if (i == code.length) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outline, RoundedCornerShape(10.dp)),
                contentAlignment = Alignment.Center
              ) { Text(code.getOrNull(i)?.toString() ?: "", style = MaterialTheme.typography.headlineSmall) }
            }
          }
          Box(Modifier.matchParentSize().alpha(0f)) { inner() }
        }
      }
    )
    Text(if (left > 0) "Expira em %02d:%02d".format(left / 60, left % 60) else "Código expirado. Pede um novo.")
    Text(error, color = MaterialTheme.colorScheme.error, textAlign = TextAlign.Center)
    TextButton({ clipboard.getText()?.text?.let { setCode(it) } }) { Text("Colar código") }
    if (wait > 0) Text("Reenviar código em ${wait}s") else TextButton({
      scope.launch {
        try {
          val r = JSONObject(Api.call("otp.request", JSONObject().put("phone", phone).put("client", "android")))
          left = r.optInt("expires_in", 600); wait = r.optInt("resend_in", 60); retriever = r.optBoolean("retriever", false); code = ""; error = ""
        } catch (e: Exception) { error = e.message ?: "Não foi possível pedir novo código" }
      }
    }) { Text("Reenviar código") }
  }
}
