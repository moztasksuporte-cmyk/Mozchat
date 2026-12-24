package mz.mozchat

import org.json.JSONArray
import org.junit.Assert.assertEquals
import org.junit.Test

class ObjectsTest {
  @Test fun listsObjects() {
    val a = JSONArray("[{\"id\":1},{\"id\":2}]")
    assertEquals(listOf(1, 2), a.objects().map { it.getInt("id") })
  }
  @Test fun emptyArray() { assertEquals(0, JSONArray("[]").objects().size) }
}
