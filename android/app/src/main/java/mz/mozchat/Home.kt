package mz.mozchat

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import org.json.JSONArray
import org.json.JSONObject

@Composable
fun BarButton(text: String, onClick: () -> Unit) {
  TextButton(onClick, colors = ButtonDefaults.textButtonColors(contentColor = Color.White)) { Text(text) }
}

@Composable
fun Home(open: (Pair<Int, String>) -> Unit, logout: () -> Unit) {
  var tab by remember { mutableStateOf(0) }
  val tabs = listOf("💬" to "Conversas", "⭕" to "Estados", "📢" to "Canais", "📞" to "Chamadas")
  Column(Modifier.fillMaxSize()) {
    Surface(color = MaterialTheme.colorScheme.primary, contentColor = Color.White) {
      Text("MozChat", Modifier.fillMaxWidth().padding(14.dp), style = MaterialTheme.typography.titleLarge)
    }
    Box(Modifier.weight(1f).padding(8.dp)) {
      when (tab) {
        0 -> Chats(open)
        1 -> Settings({ tab = 0 }, logout)
        2 -> Spaces { tab = 0 }
        else -> CallsLog()
      }
    }
    NavigationBar {
      tabs.forEachIndexed { i, t -> NavigationBarItem(selected = tab == i, onClick = { tab = i }, icon = { Text(t.first) }, label = { Text(t.second) }) }
    }
  }
}

@Composable
fun CallsLog() {
  var list by remember { mutableStateOf(listOf<JSONObject>()) }
  var info by remember { mutableStateOf("") }
  LaunchedEffect(Unit) { try { list = JSONArray(Api.call("calls")).objects() } catch (e: Exception) { info = e.message ?: "Sem ligação" } }
  Column {
    Text("Chamadas", style = MaterialTheme.typography.titleLarge)
    Text(info, color = MaterialTheme.colorScheme.error)
    LazyColumn {
      items(list) { c ->
        val kind = if (c.getString("type") == "video") "Vídeo" else "Voz"
        val result = if (c.isNull("seconds")) "não atendida" else "${c.getInt("seconds")} s"
        Text("$kind · ${c.getString("created_at")} · $result", Modifier.padding(12.dp))
      }
    }
  }
}
