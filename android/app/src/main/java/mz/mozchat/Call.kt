package mz.mozchat

import android.Manifest
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.viewinterop.AndroidView
import kotlin.coroutines.resume
import kotlin.coroutines.resumeWithException
import kotlin.coroutines.suspendCoroutine
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject
import org.webrtc.*

data class CallInfo(val id: Int, val conversation: Int, val video: Boolean, val offer: String?)

private suspend fun sdp(block: (SdpObserver) -> Unit): SessionDescription? = suspendCoroutine { k ->
  block(object : SdpObserver {
    override fun onCreateSuccess(d: SessionDescription) = k.resume(d)
    override fun onSetSuccess() = k.resume(null)
    override fun onCreateFailure(e: String) = k.resumeWithException(IllegalStateException(e))
    override fun onSetFailure(e: String) = k.resumeWithException(IllegalStateException(e))
  })
}

@Composable
fun CallScreen(call: CallInfo, close: () -> Unit) {
  val context = LocalContext.current
  val scope = rememberCoroutineScope()
  val egl = remember { EglBase.create() }
  val remote = remember { SurfaceViewRenderer(context).apply { init(egl.eglBaseContext, null) } }
  var granted by remember { mutableStateOf(false) }
  var status by remember { mutableStateOf("A ligar…") }
  var id by remember { mutableStateOf(call.id) }
  var audio by remember { mutableStateOf<AudioTrack?>(null) }
  var camera by remember { mutableStateOf<CameraVideoCapturer?>(null) }
  val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { r -> if (r.values.all { it }) granted = true else close() }
  fun hangup() { scope.launch { if (id > 0) runCatching { Api.call("calls.end", JSONObject().put("id", id)) }; close() } }
  BackHandler { hangup() }
  LaunchedEffect(Unit) { ask.launch(if (call.video) arrayOf(Manifest.permission.RECORD_AUDIO, Manifest.permission.CAMERA) else arrayOf(Manifest.permission.RECORD_AUDIO)) }
  DisposableEffect(Unit) { onDispose { remote.release(); egl.release() } }

  if (granted) {
    var peer by remember { mutableStateOf<PeerConnection?>(null) }
    DisposableEffect(Unit) {
      PeerConnectionFactory.initialize(PeerConnectionFactory.InitializationOptions.builder(context.applicationContext).createInitializationOptions())
      val factory = PeerConnectionFactory.builder()
        .setVideoEncoderFactory(DefaultVideoEncoderFactory(egl.eglBaseContext, true, true))
        .setVideoDecoderFactory(DefaultVideoDecoderFactory(egl.eglBaseContext)).createPeerConnectionFactory()
      val config = PeerConnection.RTCConfiguration(listOf(PeerConnection.IceServer.builder("stun:stun.l.google.com:19302").createIceServer()))
      val pc = factory.createPeerConnection(config, object : PeerConnection.Observer {
        override fun onTrack(t: RtpTransceiver) { (t.receiver.track() as? VideoTrack)?.addSink(remote) }
        override fun onSignalingChange(s: PeerConnection.SignalingState) {}
        override fun onIceConnectionChange(s: PeerConnection.IceConnectionState) { status = if (s == PeerConnection.IceConnectionState.CONNECTED) "Em chamada" else s.name }
        override fun onIceConnectionReceivingChange(b: Boolean) {}
        override fun onIceGatheringChange(s: PeerConnection.IceGatheringState) {}
        override fun onIceCandidate(c: IceCandidate) {}
        override fun onIceCandidatesRemoved(c: Array<out IceCandidate>) {}
        override fun onAddStream(s: MediaStream) {}
        override fun onRemoveStream(s: MediaStream) {}
        override fun onDataChannel(d: DataChannel) {}
        override fun onRenegotiationNeeded() {}
      })!!
      val audioSource = factory.createAudioSource(MediaConstraints())
      audio = factory.createAudioTrack("a", audioSource).also { pc.addTrack(it, listOf("s")) }
      var helper: SurfaceTextureHelper? = null
      var source: VideoSource? = null
      if (call.video) {
        val cameras = Camera2Enumerator(context)
        val name = cameras.deviceNames.firstOrNull { cameras.isFrontFacing(it) } ?: cameras.deviceNames.first()
        val capturer = cameras.createCapturer(name, null)
        helper = SurfaceTextureHelper.create("cam", egl.eglBaseContext)
        source = factory.createVideoSource(false)
        capturer.initialize(helper, context, source!!.capturerObserver)
        capturer.startCapture(640, 480, 30)
        pc.addTrack(factory.createVideoTrack("v", source), listOf("s"))
        camera = capturer
      }
      peer = pc
      onDispose { camera?.stopCapture(); camera?.dispose(); pc.dispose(); source?.dispose(); audioSource.dispose(); helper?.dispose(); factory.dispose() }
    }
    LaunchedEffect(peer) {
      val pc = peer ?: return@LaunchedEffect
      suspend fun gathered(): String {
        repeat(30) { if (pc.iceGatheringState() != PeerConnection.IceGatheringState.COMPLETE) delay(100) }
        return pc.localDescription.description
      }
      try {
        val offer = call.offer
        if (offer == null) {
          val local = sdp { pc.createOffer(it, MediaConstraints()) }!!
          sdp { pc.setLocalDescription(it, local) }
          val body = JSONObject().put("conversation_id", call.conversation).put("type", if (call.video) "video" else "voice").put("sdp", gathered())
          id = JSONObject(Api.call("calls.start", body)).getInt("id")
        } else {
          sdp { pc.setRemoteDescription(it, SessionDescription(SessionDescription.Type.OFFER, offer)) }
          val local = sdp { pc.createAnswer(it, MediaConstraints()) }!!
          sdp { pc.setLocalDescription(it, local) }
          Api.call("calls.answer", JSONObject().put("id", id).put("sdp", gathered()))
        }
        var answered = offer != null
        while (true) {
          delay(2000)
          val state = JSONObject(Api.call("calls.state&id=$id"))
          if (state.getBoolean("ended")) { close(); break }
          if (!answered && !state.isNull("answer")) {
            sdp { pc.setRemoteDescription(it, SessionDescription(SessionDescription.Type.ANSWER, state.getString("answer"))) }
            answered = true
          }
        }
      } catch (e: kotlinx.coroutines.CancellationException) { throw e }
      catch (e: Exception) { status = e.message ?: "Falha na chamada" }
    }
  }
  Column(Modifier.fillMaxSize()) {
    Text(status)
    if (call.video) AndroidView({ remote }, Modifier.weight(1f).fillMaxWidth()) else Spacer(Modifier.weight(1f))
    Row {
      TextButton({ audio?.let { it.setEnabled(!it.enabled()) } }) { Text("Microfone") }
      if (call.video) TextButton({ camera?.switchCamera(null) }) { Text("Trocar câmara") }
      Button({ hangup() }) { Text("Desligar") }
    }
  }
}
