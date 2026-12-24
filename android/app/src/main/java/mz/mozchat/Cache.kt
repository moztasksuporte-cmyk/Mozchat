package mz.mozchat

import android.content.Context
import androidx.room.*
import org.json.JSONArray

@Entity data class Saved(@PrimaryKey val key: String, val json: String)
@Dao interface SavedDao {
  @Query("SELECT json FROM Saved WHERE `key` = :key") suspend fun get(key: String): String?
  @Insert(onConflict = OnConflictStrategy.REPLACE) suspend fun put(item: Saved)
  @Query("DELETE FROM Saved") suspend fun clear()
}
@Database(entities = [Saved::class], version = 1, exportSchema = false)
abstract class CacheDb : RoomDatabase() { abstract fun dao(): SavedDao }

object Cache {
  private var dao: SavedDao? = null
  fun init(context: Context) { if (dao == null) dao = Room.databaseBuilder(context.applicationContext, CacheDb::class.java, "mz").build().dao() }
  private fun key(route: String) = when {
    route.startsWith("messages&") -> route.substringBefore("&after=")
    route in listOf("me", "conversations", "groups") -> route
    else -> null
  }
  suspend fun clear() { dao?.clear() }
  suspend fun save(route: String, text: String) {
    val k = key(route) ?: return
    if (!route.startsWith("messages&")) { dao?.put(Saved(k, text)); return }
    val all = LinkedHashMap<Int, org.json.JSONObject>()
    dao?.get(k)?.let { old -> JSONArray(old).objects().forEach { all[it.getInt("id")] = it } }
    JSONArray(text).objects().filter { it.isNull("expires_at") }.forEach { all[it.getInt("id")] = it }
    dao?.put(Saved(k, JSONArray(all.values.toList().takeLast(200)).toString()))
  }
  suspend fun load(route: String): String? {
    val text = dao?.get(key(route) ?: return null) ?: return null
    if (!route.startsWith("messages&")) return text
    val after = route.substringAfter("&after=").toInt()
    return JSONArray(JSONArray(text).objects().filter { it.getInt("id") > after }).toString()
  }
}
