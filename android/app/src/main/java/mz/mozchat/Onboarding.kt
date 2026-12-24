package mz.mozchat

import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import org.json.JSONObject

// Sem e-mail verificado e sem nome não se entra (como no WhatsApp)
@Composable
fun Gate(ready: () -> Unit, logout: () -> Unit) {
  val scope = rememberCoroutineScope()
  val context = LocalContext.current
  var step by remember { mutableStateOf("") }
  var code by remember { mutableStateOf("") }
  var name by remember { mutableStateOf("") }
  var secret by remember { mutableStateOf("") }
  var accountPass by remember { mutableStateOf("") }
  var meId by remember { mutableStateOf(0) }
  var meUser by remember { mutableStateOf("") }
  var photo by remember { mutableStateOf<Uri?>(null) }
  var info by remember { mutableStateOf("") }
  var version by remember { mutableStateOf(0) }
  val pick = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { photo = it }
  fun run(block: suspend () -> Unit) { scope.launch { try { block(); info = "" } catch (e: Exception) { info = e.message ?: "Falha" } } }
  LaunchedEffect(version) {
    try {
      val me = JSONObject(Api.call("me"))
      step = if (me.getInt("email_verified") == 0 && me.optInt("phone_verified") == 0) "verify" else if (me.getString("name").isBlank()) "setup" else "ok"
      meId = me.getInt("id"); meUser = me.getString("phone")
      if (step == "ok") {
        if (Crypto.load(meId)) ready()
        else if (JSONObject(Api.call("keys.get&user_id=$meId")).isNull("public_key")) { Crypto.generate(meId); step = "backup" }
        else step = "restore"
      }
    } catch (e: Exception) { info = e.message ?: "Sem ligação" }
  }
  Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
    when (step) {
      "verify" -> {
        Text("Verifique o seu e-mail", style = MaterialTheme.typography.headlineSmall)
        Text("Enviámos um código de 6 dígitos.")
        OutlinedTextField(code, { code = it }, Modifier.fillMaxWidth(), label = { Text("Código") })
        Button({ run { Api.call("email.verify", JSONObject().put("code", code.trim())); version++ } }) { Text("Verificar") }
        TextButton({ run { Api.call("email.resend", JSONObject()); info = "Código enviado" } }) { Text("Reenviar código") }
      }
      "setup" -> {
        Text("O seu perfil", style = MaterialTheme.typography.headlineSmall)
        OutlinedTextField(name, { name = it }, Modifier.fillMaxWidth(), label = { Text("O seu nome") })
        TextButton({ pick.launch("image/*") }) { Text(if (photo == null) "Escolher foto (opcional)" else "Foto escolhida ✓") }
        Button({ run {
          if (name.isBlank()) error("Escreva o seu nome")
          Api.call("profile.update", JSONObject().put("name", name.trim()).put("about", ""))
          photo?.let { uploadTo(context, it, "profile.photo", emptyMap()) }
          version++
        } }) { Text("Continuar") }
      }
      "backup" -> {
        Text("Cópia das chaves", style = MaterialTheme.typography.headlineSmall)
        Text("Crie uma palavra-passe só para a cópia das chaves (diferente da da conta). Sem ela não poderá ler as conversas antigas num aparelho novo.")
        OutlinedTextField(secret, { secret = it }, Modifier.fillMaxWidth(), label = { Text("Palavra-passe da cópia") })
        Button({ run { Crypto.saveBackup(secret); ready() } }) { Text("Guardar cópia") }
        TextButton({ ready() }) { Text("Fazer depois") }
      }
      "restore" -> {
        Text("Conversas cifradas", style = MaterialTheme.typography.headlineSmall)
        Text("Escreva a palavra-passe da cópia das chaves para ler as conversas antigas neste aparelho.")
        OutlinedTextField(secret, { secret = it }, Modifier.fillMaxWidth(), label = { Text("Palavra-passe da cópia") })
        Button({ run { Crypto.restore(meId, secret); ready() } }) { Text("Restaurar") }
        Text("Ou comece de novo: as mensagens cifradas antigas ficam ilegíveis.")
        OutlinedTextField(accountPass, { accountPass = it }, Modifier.fillMaxWidth(), label = { Text("Palavra-passe da conta (ou código aprovado pelo administrador)") })
        TextButton({ run { Api.call("otp.request", JSONObject().put("phone", meUser).put("client", "android")); info = "Pedido enviado. Peça o código ao administrador." } }) { Text("Pedir código ao administrador") }
        TextButton({ run {
          val proof = if (accountPass.length == 6 && accountPass.all { it.isDigit() }) JSONObject().put("code", accountPass) else JSONObject().put("password", accountPass)
          Api.call("keys.reset", proof); Crypto.generate(meId); step = "backup"
        } }) { Text("Começar de novo") }
      }
      else -> Text("A carregar…")
    }
    Text(info)
    TextButton(logout) { Text("Sair") }
  }
}
