package mz.mozchat

import java.net.HttpURLConnection
import java.net.URL
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject

object Api {
  var base = ""
  var token = ""
  suspend fun call(route: String, data: JSONObject? = null): String = withContext(Dispatchers.IO) {
    try {
    val c = URL("${base.trimEnd('/')}/api.php?r=$route").openConnection() as HttpURLConnection
    try {
      c.connectTimeout = 10000; c.readTimeout = 10000
      c.setRequestProperty("X-Auth-Token", token)
      if (data != null) {
        c.requestMethod = "POST"; c.doOutput = true
        c.setRequestProperty("Content-Type", "application/json")
        c.outputStream.use { it.write(data.toString().toByteArray()) }
      }
      val ok = c.responseCode < 400
      val text = (if (ok) c.inputStream else c.errorStream)?.bufferedReader()?.use { it.readText() } ?: ""
      if (!ok) error(runCatching { JSONObject(text).getString("error") }.getOrDefault("Erro ${c.responseCode}"))
      if (data == null) Cache.save(route, text)
      if (route == "logout") Cache.clear()
      text
    } finally { c.disconnect() }
    } catch (e: java.io.IOException) {
      (if (data == null) Cache.load(route) else null) ?: throw e
    }
  }
}
