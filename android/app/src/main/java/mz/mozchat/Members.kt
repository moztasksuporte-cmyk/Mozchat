package mz.mozchat

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

@Composable
fun Members(group: Int, close: () -> Unit) {
  val scope = rememberCoroutineScope()
  var list by remember { mutableStateOf(listOf<JSONObject>()) }
  var user by remember { mutableStateOf("") }
  var info by remember { mutableStateOf("") }
  var version by remember { mutableStateOf(0) }
  fun run(block: suspend () -> Unit) { scope.launch { try { block(); info = ""; version++ } catch (e: Exception) { info = e.message ?: "Falha" } } }
  LaunchedEffect(version) { try { list = JSONArray(Api.call("groups.members&group_id=$group")).objects() } catch (e: Exception) { info = e.message ?: "Sem ligação" } }
  AlertDialog(onDismissRequest = close, title = { Text("Membros") }, confirmButton = { TextButton(close) { Text("Fechar") } }, text = {
    Column(androidx.compose.ui.Modifier.verticalScroll(rememberScrollState())) {
      list.forEach { m ->
        Row {
          Text("${m.getString("name")} (${m.getString("role")})")
          TextButton({ run { Api.call("groups.remove", JSONObject().put("group_id", group).put("user_id", m.getInt("user_id"))) } }) { Text("Remover") }
        }
      }
      OutlinedTextField(user, { user = it }, label = { Text("Utilizador a adicionar") })
      TextButton({ run {
        val found = JSONArray(Api.call("users.find&q=" + java.net.URLEncoder.encode(user.trim(), "UTF-8"))).getJSONObject(0)
        Api.call("groups.add", JSONObject().put("group_id", group).put("user_id", found.getInt("id")))
      } }) { Text("Adicionar") }
      Text(info)
    }
  })
}
