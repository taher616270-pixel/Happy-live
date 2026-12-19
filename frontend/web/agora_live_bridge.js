// Live 1.0.112 web engine bridge: the package rides UTD Stream; the web
// track's engine is the project's Agora (same SDK as agora_bridge.js).
// Host publishes camera+mic into #happy-live-live-video, viewers
// subscribe to the host's video+audio. Separate client from the voice
// rooms bridge so rooms are untouched.
(function () {
  "use strict";
  let client = null;
  let localAudio = null;
  let localVideo = null;
  let joining = false;

  function container() {
    let el = document.getElementById("happy-live-live-video");
    if (!el) {
      el = document.createElement("div");
      el.id = "happy-live-live-video";
      el.style.cssText =
        "position:fixed;inset:0;z-index:0;background:#000;pointer-events:none;";
      document.body.appendChild(el);
    }
    el.style.display = "block";
    return el;
  }
  function hide() {
    const el = document.getElementById("happy-live-live-video");
    if (el) { el.innerHTML = ""; el.style.display = "none"; }
  }
  async function waitSdk() {
    for (let i = 0; i < 100 && !window.AgoraRTC; i++)
      await new Promise((r) => setTimeout(r, 200));
    if (!window.AgoraRTC) throw new Error("Agora SDK unavailable");
  }

  async function join(appId, channel, token, uid, publish) {
    if (joining) return;
    joining = true;
    try {
      await waitSdk();
      await leave();
      client = window.AgoraRTC.createClient({ mode: "live", codec: "vp8" });
      await client.setClientRole(publish ? "host" : "audience");
      client.on("user-published", async (user, mediaType) => {
        await client.subscribe(user, mediaType);
        if (mediaType === "video" && user.videoTrack)
          user.videoTrack.play(container());
        if (mediaType === "audio" && user.audioTrack) user.audioTrack.play();
      });
      client.on("user-unpublished", (user, mediaType) => {
        if (mediaType === "video") hide();
      });
      await client.join(appId, channel, token, uid);
      if (publish) {
        [localAudio, localVideo] = await window.AgoraRTC.createMicrophoneAndCameraTracks();
        localVideo.play(container());
        await client.publish([localAudio, localVideo]);
      }
    } finally {
      joining = false;
    }
  }
  async function leave() {
    try { if (localAudio) { localAudio.stop(); localAudio.close(); } } catch (_) {}
    try { if (localVideo) { localVideo.stop(); localVideo.close(); } } catch (_) {}
    localAudio = null; localVideo = null;
    if (client) {
      try { await client.leave(); } catch (_) {}
      client = null;
    }
    hide();
  }
  async function flipCamera() {
    if (!localVideo || !window.AgoraRTC) return;
    const cameras = await window.AgoraRTC.getCameras();
    if (cameras.length < 2) return;
    const current = localVideo.getTrackLabel();
    const next = cameras.find((c) => c.label !== current) || cameras[0];
    await localVideo.setDevice(next.deviceId);
  }
  async function setMuted(muted) {
    if (localAudio) await localAudio.setMuted(!!muted);
  }
  window.happyLiveLive = { join, leave, flipCamera, setMuted };
})();
