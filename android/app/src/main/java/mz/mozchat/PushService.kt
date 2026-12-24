package mz.mozchat

import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.MainScope
import kotlinx.coroutines.launch
import org.json.JSONObject

class PushService : FirebaseMessagingService() {
  override fun onNewToken(token: String) { register(token) }
  override fun onMessageReceived(message: RemoteMessage) { showNotice(this) }
}

fun register(token: String) {
  if (Api.token.isEmpty()) return
  MainScope().launch { runCatching { Api.call("push.register", JSONObject().put("token", token)) } }
}
