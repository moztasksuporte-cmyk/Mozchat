package mz.mozchat

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

@Composable
fun Settings(back: () -> Unit, logout: () -> Unit) {
  BackHandler(onBack = back)
  val scope = rememberCoroutineScope()
  var name by remember { mutableStateOf("") }
  var about by remember { mutableStateOf("") }
  var status by remember { mutableStateOf("") }
  var info by remember { mutableStateOf("") }
  var code by remember { mutableStateOf("") }
  var statuses by remember { mutableStateOf(listOf<String>()) }
  var version by remember { mutableStateOf(0) }
  fun run(block: suspend () -> Unit) { scope.launch { try { block(); info = "Feito"; version++ } catch (e: Exception) { info = e.message ?: "Falha" } } }
  LaunchedEffect(version) {
    try {
      val me = JSONObject(Api.call("me"))
      name = me.getString("name"); about = if (me.isNull("about")) "" else me.getString("about")
      statuses = JSONArray(Api.call("status")).objects().map { if (it.isNull("body")) "Ficheiro" else it.getString("body") }
    } catch (e: Exception) { info = e.message ?: "Sem ligação" }
  }
  Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
    Text("Estados e perfil", style = MaterialTheme.typography.titleLarge)
    OutlinedTextField(name, { name = it }, Modifier.fillMaxWidth(), label = { Text("Nome") })
    OutlinedTextField(about, { about = it }, Modifier.fillMaxWidth(), label = { Text("Sobre") })
    Button({ run { Api.call("profile.update", JSONObject().put("name", name).put("about", about)) } }) { Text("Guardar perfil") }
    OutlinedTextField(code, { code = it }, Modifier.fillMaxWidth(), label = { Text("Código recebido no e-mail") })
    Row {
      Button({ run { Api.call("email.verify", JSONObject().put("code", code)); code = "" } }) { Text("Verificar e-mail") }
      TextButton({ run { Api.call("email.resend", JSONObject()) } }) { Text("Reenviar código") }
    }
    OutlinedTextField(status, { status = it }, Modifier.fillMaxWidth(), label = { Text("Novo estado (24 h)") })
    Button({ run { Api.call("status.post", JSONObject().put("text", status)); status = "" } }) { Text("Publicar") }
    Text(info)
    LazyColumn(Modifier.weight(1f)) { items(statuses) { Text(it, Modifier.padding(8.dp)) } }
    Text("Hash SMS da app (para o administrador): ${appHash(androidx.compose.ui.platform.LocalContext.current)}", style = MaterialTheme.typography.labelSmall)
    OutlinedButton({ scope.launch { runCatching { Api.call("logout", JSONObject()) }; logout() } }) { Text("Sair da conta") }
  }
}
