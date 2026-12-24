package mz.mozchat

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.content.Context
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

fun showNotice(context: Context) {
  val manager = context.getSystemService(NotificationManager::class.java)
  manager.createNotificationChannel(NotificationChannel("mz", "MozChat", NotificationManager.IMPORTANCE_DEFAULT))
  manager.notify(1, Notification.Builder(context, "mz").setSmallIcon(R.drawable.icon).setContentTitle("MozChat").setContentText("Nova actividade").setAutoCancel(true).build())
}

// Só funciona com a aplicação aberta; push com a app fechada precisa de outro serviço
@Composable
fun Notices() {
  val context = LocalContext.current
  LaunchedEffect(Unit) {
    var seen = -1
    while (true) {
      runCatching {
        val top = JSONArray(Api.call("notifications")).objects().firstOrNull()?.getInt("id") ?: 0
        if (seen >= 0 && top > seen) showNotice(context)
        seen = top
      }
      delay(10000)
    }
  }
}

@Composable
fun Spaces(back: () -> Unit) {
  BackHandler(onBack = back)
  val scope = rememberCoroutineScope()
  var kind by remember { mutableStateOf("channels") }
  var version by remember { mutableStateOf(0) }
  var list by remember { mutableStateOf(listOf<JSONObject>()) }
  var posts by remember { mutableStateOf(listOf<String>()) }
  var selected by remember { mutableStateOf<JSONObject?>(null) }
  var input by remember { mutableStateOf("") }
  var info by remember { mutableStateOf("") }
  fun run(block: suspend () -> Unit) { scope.launch { try { block(); info = ""; version++ } catch (e: Exception) { info = e.message ?: "Falha" } } }
  val channels = kind == "channels"
  LaunchedEffect(kind, version, selected) {
    try {
      list = JSONArray(Api.call(kind)).objects()
      val s = selected
      posts = if (s == null) listOf() else
        JSONArray(Api.call((if (channels) "channels.posts" else "communities.announcements") + "&id=" + s.getInt("id"))).objects()
          .map { if (it.isNull("body")) "Ficheiro" else it.getString("body") }
    } catch (e: Exception) { info = e.message ?: "Sem ligação" }
  }
  Column {
    Text("Canais e comunidades", style = MaterialTheme.typography.titleLarge)
    Row {
      TextButton({ kind = "channels"; selected = null }) { Text("Canais") }
      TextButton({ kind = "communities"; selected = null }) { Text("Comunidades") }
    }
    OutlinedTextField(input, { input = it }, Modifier.fillMaxWidth(), label = { Text(if (selected == null) "Nome ou código de convite" else "Publicação") })
    val s = selected
    if (s == null) Row {
      Button({ run { Api.call("$kind.create", JSONObject().put("name", input)); input = "" } }) { Text("Criar") }
      TextButton({ run { Api.call("groups.join", JSONObject().put("token", input.trim())); input = "" } }) { Text("Entrar em grupo") }
    } else Row {
      TextButton({ selected = null }) { Text("Voltar") }
      if (channels) TextButton({ run { Api.call("channels.follow", JSONObject().put("id", s.getInt("id"))) } }) { Text("Seguir") }
      if (s.optString("role") == "admin") Button({ run {
        Api.call(if (channels) "channels.post" else "communities.announce", JSONObject().put("id", s.getInt("id")).put("text", input)); input = ""
      } }) { Text("Publicar") }
    }
    Text(info, color = MaterialTheme.colorScheme.error)
    LazyColumn {
      if (selected == null) items(list) { Text(it.getString("name"), Modifier.fillMaxWidth().clickable { selected = it }.padding(16.dp)) }
      else items(posts) { Text(it, Modifier.padding(8.dp)) }
    }
  }
}
