package mz.mozchat

import android.content.Context
import android.net.Uri
import java.io.ByteArrayOutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.util.UUID
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

private fun connect(route: String) = (URL("${Api.base.trimEnd('/')}/api.php?r=$route").openConnection() as HttpURLConnection)
  .apply { setRequestProperty("X-Auth-Token", Api.token); connectTimeout = 10000; readTimeout = 30000 }

suspend fun upload(context: Context, uri: Uri, conversation: Int) =
  uploadTo(context, uri, "files.send", mapOf("conversation_id" to "$conversation", "client_uuid" to UUID.randomUUID().toString()))

suspend fun uploadTo(context: Context, uri: Uri, route: String, fields: Map<String, String>) = withContext(Dispatchers.IO) {
  val bytes = context.contentResolver.openInputStream(uri)?.use { input ->
    val out = ByteArrayOutputStream(); val buffer = ByteArray(8192)
    while (true) {
      val n = input.read(buffer); if (n < 0) break
      out.write(buffer, 0, n); if (out.size() > 10 * 1024 * 1024) error("Máximo 10 MB")
    }
    out.toByteArray()
  } ?: error("Ficheiro ilegível")
  val mark = "mz" + UUID.randomUUID()
  val c = connect(route)
  try {
    c.requestMethod = "POST"; c.doOutput = true
    c.setRequestProperty("Content-Type", "multipart/form-data; boundary=$mark")
    c.outputStream.use { o ->
      fun put(s: String) = o.write(s.toByteArray())
      for ((k, v) in fields)
        put("--$mark\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n")
      put("--$mark\r\nContent-Disposition: form-data; name=\"file\"; filename=\"anexo\"\r\nContent-Type: application/octet-stream\r\n\r\n")
      o.write(bytes); put("\r\n--$mark--\r\n")
    }
    if (c.responseCode >= 400) error("Envio recusado (${c.responseCode})")
  } finally { c.disconnect() }
}

suspend fun download(context: Context, attachment: Int, target: Uri) = withContext(Dispatchers.IO) {
  val c = connect("files.get&id=$attachment")
  try {
    if (c.responseCode >= 400) error("Ficheiro indisponível")
    val out = context.contentResolver.openOutputStream(target) ?: error("Não foi possível guardar")
    out.use { o -> c.inputStream.use { it.copyTo(o) } }
  } finally { c.disconnect() }
}
