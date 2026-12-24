package mz.mozchat

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.ui.platform.LocalContext
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import java.util.UUID
import android.Manifest
import android.content.pm.PackageManager
import android.media.MediaRecorder
import android.net.Uri
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

fun JSONArray.objects() = List(length()) { getJSONObject(it) }

class MainActivity : ComponentActivity() {
  override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)
    if (android.os.Build.VERSION.SDK_INT >= 33) requestPermissions(arrayOf("android.permission.POST_NOTIFICATIONS"), 1)
    Cache.init(this)
    Crypto.init(this)
    val prefs = getSharedPreferences("mozchat", MODE_PRIVATE)
    Api.base = prefs.getString("base", "http://192.168.1.10/mozchat/public")!!
    Api.token = prefs.getString("token", "")!!
    setContent {
      MaterialTheme(colorScheme = if (isSystemInDarkTheme()) darkColorScheme(primary = Color(0xFF00A884), primaryContainer = Color(0xFF005C4B), background = Color(0xFF111B21), surface = Color(0xFF111B21), surfaceVariant = Color(0xFF202C33))
        else lightColorScheme(primary = Color(0xFF008069), primaryContainer = Color(0xFFD9FDD3), background = Color.White, surface = Color.White, surfaceVariant = Color.White)) {
        Surface(Modifier.fillMaxSize()) {
          Box(Modifier.safeDrawingPadding().padding(4.dp)) {
            var logged by remember { mutableStateOf(Api.token.isNotEmpty()) }
            var ready by remember { mutableStateOf(false) }
            var chat by remember { mutableStateOf<Pair<Int, String>?>(null) }
            val save = { prefs.edit().putString("base", Api.base).putString("token", Api.token).apply() }
            val current = chat
            if (logged) Notices()
            LaunchedEffect(logged) {
              if (logged) runCatching { com.google.firebase.messaging.FirebaseMessaging.getInstance().token.addOnSuccessListener { register(it) } }
            }
            when {
              !logged -> AuthFlow { save(); logged = true }
              !ready -> Gate({ ready = true }) { Api.token = ""; save(); logged = false }
              current == null -> Home({ chat = it }) { Api.token = ""; save(); logged = false; ready = false; kotlinx.coroutines.MainScope().launch { Cache.clear() } }
              else -> Chat(current.first, current.second) { chat = null }
            }
          }
        }
      }
    }
  }
}

@Composable
fun Login(done: () -> Unit) {
  val scope = rememberCoroutineScope()
  var server by remember { mutableStateOf(Api.base) }
  var phone by remember { mutableStateOf("") }
  var pass by remember { mutableStateOf("") }
  var error by remember { mutableStateOf("") }
  var email by remember { mutableStateOf("") }
  Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
    Text("MozChat", style = MaterialTheme.typography.headlineLarge)
    Text("Aproximando pessoas, sem fronteiras.")
    OutlinedTextField(server, { server = it }, Modifier.fillMaxWidth(), label = { Text("Servidor") })
    OutlinedTextField(email, { email = it }, Modifier.fillMaxWidth(), label = { Text("E-mail") })
    OutlinedTextField(phone, { phone = it }, Modifier.fillMaxWidth(), label = { Text("Telefone") })
    OutlinedTextField(pass, { pass = it }, Modifier.fillMaxWidth(), label = { Text("Palavra-passe") }, visualTransformation = PasswordVisualTransformation())
    Button({ scope.launch {
      try {
        Api.base = server.trim(); Api.token = ""
        val r = Api.call("login", JSONObject().put("login", email.ifBlank { phone }).put("password", pass).put("device", "Android"))
        Api.token = JSONObject(r).getString("token"); done()
      } catch (e: Exception) { error = e.message ?: "Falha de ligação" }
    } }, Modifier.fillMaxWidth()) { Text("Entrar") }
    Text(error, color = MaterialTheme.colorScheme.error)
  }
}

@Composable
fun Chats(open: (Pair<Int, String>) -> Unit) {
  val scope = rememberCoroutineScope()
  var list by remember { mutableStateOf(listOf<Pair<Int, String>>()) }
  var find by remember { mutableStateOf("") }
  var error by remember { mutableStateOf("") }
  LaunchedEffect(Unit) {
    while (true) {
      try {
        val all = JSONArray(Api.call("conversations")).objects() + JSONArray(Api.call("groups")).objects()
        list = all.map { it.getInt("conversation_id") to it.getString("name") }
        error = ""
      } catch (e: Exception) { error = e.message ?: "Sem ligação" }
      delay(5000)
    }
  }
  Column {
    OutlinedTextField(find, { find = it }, Modifier.fillMaxWidth(), label = { Text("Pesquisar ou escrever utilizador") })
    Button({ scope.launch {
      try {
        val user = JSONArray(Api.call("users.find&q=" + java.net.URLEncoder.encode(find.trim(), "UTF-8"))).getJSONObject(0)
        val c = JSONObject(Api.call("conversations.open", JSONObject().put("user_id", user.getInt("id"))))
        open(c.getInt("conversation_id") to user.getString("name"))
      } catch (e: Exception) { error = "Utilizador não encontrado ou sem ligação" }
    } }) { Text("Nova conversa") }
    Text(error, color = MaterialTheme.colorScheme.error)
    LazyColumn { items(list.filter { it.second.contains(find.trim(), ignoreCase = true) }) { c ->
      Row(Modifier.fillMaxWidth().clickable { open(c) }.padding(horizontal = 12.dp, vertical = 10.dp), verticalAlignment = androidx.compose.ui.Alignment.CenterVertically) {
        Box(Modifier.size(48.dp).background(MaterialTheme.colorScheme.primary, androidx.compose.foundation.shape.CircleShape), contentAlignment = androidx.compose.ui.Alignment.Center) {
          Text(c.second.take(1).uppercase(), color = Color.White, style = MaterialTheme.typography.titleLarge)
        }
        Text(c.second, Modifier.padding(start = 12.dp), style = MaterialTheme.typography.titleMedium)
      }
      HorizontalDivider(Modifier.padding(start = 72.dp))
    } }
  }
}

@Composable
fun Chat(id: Int, name: String, back: () -> Unit) {
  BackHandler(onBack = back)
  val scope = rememberCoroutineScope()
  var messages by remember { mutableStateOf(listOf<JSONObject>()) }
  var selected by remember { mutableStateOf<JSONObject?>(null) }
  var attachment by remember { mutableStateOf(0) }
  var me by remember { mutableStateOf(0) }
  var version by remember { mutableStateOf(0) }
  var call by remember { mutableStateOf<CallInfo?>(null) }
  var group by remember { mutableStateOf(0) }
  var peer by remember { mutableStateOf(0) }
  var plain by remember { mutableStateOf(false) }
  var showMembers by remember { mutableStateOf(false) }
  var text by remember { mutableStateOf("") }
  var error by remember { mutableStateOf("") }
  LaunchedEffect(id) {
    runCatching { peer = JSONArray(Api.call("conversations")).objects().firstOrNull { it.getInt("conversation_id") == id }?.getInt("user_id") ?: 0 }
    runCatching { group = JSONArray(Api.call("groups")).objects().firstOrNull { it.getInt("conversation_id") == id }?.getInt("id") ?: 0 }
    while (group == 0) {
      runCatching {
        val c = JSONArray(Api.call("calls.incoming")).objects().firstOrNull()
        if (c != null && call == null) call = CallInfo(c.getInt("id"), id, c.getString("type") == "video", c.getString("offer"))
      }
      delay(3000)
    }
  }
  call?.let { c -> CallScreen(c) { call = null }; return }
  if (showMembers) Members(group) { showMembers = false }
  val context = LocalContext.current
  fun run(block: suspend () -> Unit) { scope.launch { try { block(); error = "" } catch (e: Exception) { error = e.message ?: "Falha" } } }
  var recorder by remember { mutableStateOf<MediaRecorder?>(null) }
  var voice by remember { mutableStateOf<java.io.File?>(null) }
  val mic = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok -> if (!ok) error = "Sem permissão do microfone" }
  fun toggleVoice() {
    val active = recorder
    if (active != null) {
      try { active.stop() } catch (e: Exception) { error = "Gravação muito curta" }
      active.release(); recorder = null
      voice?.let { f -> run { upload(context, Uri.fromFile(f), id); f.delete() } }
    } else if (context.checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) mic.launch(Manifest.permission.RECORD_AUDIO)
    else try {
      val f = java.io.File(context.cacheDir, "voz-${System.currentTimeMillis()}.m4a"); voice = f
      @Suppress("DEPRECATION") val r = MediaRecorder()
      r.setAudioSource(MediaRecorder.AudioSource.MIC); r.setOutputFormat(MediaRecorder.OutputFormat.MPEG_4); r.setAudioEncoder(MediaRecorder.AudioEncoder.AAC)
      r.setOutputFile(f.absolutePath); r.prepare(); r.start(); recorder = r
    } catch (e: Exception) { error = e.message ?: "Não foi possível gravar" }
  }
  val pick = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri -> if (uri != null) run { upload(context, uri, id) } }
  val saveAs = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument("application/octet-stream")) { uri -> if (uri != null) run { download(context, attachment, uri) } }
  LaunchedEffect(id, version, peer) {
    var last = 0
    messages = listOf()
    runCatching { me = JSONObject(Api.call("me")).getInt("id") }
    while (true) {
      try {
        val rows = JSONArray(Api.call("messages&conversation_id=$id&after=$last")).objects()
        if (rows.isNotEmpty()) {
          last = rows.last().getInt("id")
          messages = messages + rows.map { r ->
            if (r.optString("type") == "e2e" && r.optInt("view_once") == 0 && peer > 0) r.put("content", Crypto.decrypt(peer, id, r.getString("content"))).put("type", "text") else r
          }
          Api.call("messages.read", JSONObject().put("conversation_id", id))
        }
        error = ""
      } catch (e: Exception) { error = e.message ?: "Sem ligação" }
      delay(3000)
    }
  }
  Column(Modifier.fillMaxSize()) {
    Row(Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.primary)) {
      BarButton("← $name", back)
      if (group > 0) BarButton("Membros") { showMembers = true } else {
        BarButton("Voz") { call = CallInfo(0, id, false, null) }
        BarButton("Vídeo") { call = CallInfo(0, id, true, null) }
      }
    }
    LazyColumn(Modifier.weight(1f).fillMaxWidth().background(if (isSystemInDarkTheme()) Color(0xFF0B141A) else Color(0xFFEFEAE2)), reverseLayout = true) { items(messages.asReversed()) { m ->
      val body = if (m.optString("type") == "e2e") "🔒 Mensagem cifrada (a cifra no Android ainda não existe)" else if (m.optInt("view_once") == 1) "Visualização única" else if (m.isNull("content")) "📎 Ficheiro" else m.getString("content")
      val reactions = if (m.isNull("reactions")) "" else "  " + m.getString("reactions")
      val tick = if (m.getInt("sender_id") != me) "" else if (m.optInt("read_count") > 0) "  ✓✓ lida" else if (m.optInt("delivered_count") > 0) "  ✓✓" else "  ✓"
      val own = m.getInt("sender_id") == me
      Row(Modifier.fillMaxWidth().padding(4.dp), horizontalArrangement = if (own) Arrangement.End else Arrangement.Start) {
        Surface(
          shape = RoundedCornerShape(12.dp),
          color = if (own) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant,
          modifier = Modifier.widthIn(max = 280.dp).clickable { selected = m }
        ) {
          Column(Modifier.padding(8.dp)) {
            if (!own) Text(m.getString("sender_name"), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
            Text(body + reactions)
            Text(m.getString("created_at").substring(11, 16) + tick, Modifier.align(androidx.compose.ui.Alignment.End), style = MaterialTheme.typography.labelSmall)
          }
        }
      }
    } }
    selected?.let { m ->
      AlertDialog(onDismissRequest = { selected = null }, title = { Text("Mensagem") }, confirmButton = { TextButton({ selected = null }) { Text("Fechar") } }, text = {
        Column {
          TextButton({ selected = null; run { Api.call("messages.react", JSONObject().put("id", m.getInt("id")).put("emoji", "👍")); version++ } }) { Text("Reagir 👍") }
          if (!m.isNull("attachment_id")) TextButton({ selected = null; attachment = m.getInt("attachment_id"); saveAs.launch("mozchat-$attachment") }) { Text("Descarregar") }
          if (m.getInt("sender_id") == me) TextButton({ selected = null; run { Api.call("messages.delete", JSONObject().put("id", m.getInt("id"))); version++ } }) { Text("Apagar para todos") }
        }
      })
    }
    Text(error, color = MaterialTheme.colorScheme.error)
    if (error.contains("não activou a cifra")) TextButton({ plain = true; error = "Toque em Enviar para enviar SEM cifra" }) { Text("Enviar sem cifra") }
    Row {
      TextButton({ pick.launch("*/*") }) { Text("📎") }
      OutlinedTextField(text, { text = it }, Modifier.weight(1f), shape = RoundedCornerShape(24.dp), placeholder = { Text("Mensagem") })
      if (text.isBlank()) Button({ toggleVoice() }) { Text(if (recorder == null) "🎤" else "⏹") }
      else Button({
        val content = text.trim()
        if (content.isNotEmpty()) scope.launch {
          try {
            val payload = JSONObject().put("conversation_id", id).put("client_uuid", UUID.randomUUID().toString())
            if (peer > 0 && !plain) payload.put("content", Crypto.encrypt(peer, id, content)).put("enc", 1) else payload.put("content", content)
            Api.call("messages.send", payload)
            text = ""; plain = false
          } catch (e: Exception) { error = e.message ?: "Não enviada" }
        }
      }) { Text("➤") }
    }
  }
}
