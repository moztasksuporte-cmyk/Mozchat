package mz.mozchat

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class OtpParseTest {
  @Test fun findsCodeInRetrieverMessage() { assertEquals("123456", extractOtp("<#> MozChat: o teu código é 123456. Válido 10 min.\nAbCdEfGhIjK")) }
  @Test fun ignoresLongerNumbers() { assertNull(extractOtp("Pedido 1234567")) }
  @Test fun noCode() { assertNull(extractOtp("Olá")) }
  @Test fun mozambiqueNumbers() {
    assertTrue(validNational("+258", "841234567")); assertFalse(validNational("+258", "121234567")); assertFalse(validNational("+258", "84123"))
  }
  @Test fun internationalNumbers() { assertTrue(validNational("+351", "912345678")); assertFalse(validNational("+351", "123")) }
}
