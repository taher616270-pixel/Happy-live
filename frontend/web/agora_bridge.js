(function () {
  "use strict";

  let client = null;
  let localAudioTrack = null;
  let localTrackPublished = false;
  let joining = false;
  let currentVolumeLevels = {};
  let audioUnlockButton = null;
  let audioEventsRegistered = false;
  let speakerMuted = false;
  const remoteAudioTracks = new Map();

  function sampleVolumeLevels() {
    if (!client) {
      currentVolumeLevels = {};
      return;
    }

    const levels = {};
    function readTrack(uid, track) {
      if (!track || typeof track.getVolumeLevel !== "function") return;
      try {
        const value = Number(track.getVolumeLevel());
        if (!Number.isFinite(value)) return;
        const level = Math.max(0, Math.min(1, value));
        if (Number(uid) > 0 && level >= 0.02) {
          levels[String(uid)] = level;
        }
      } catch (_) {
        // A track can be replaced while Agora is updating it.
      }
    }

    if (localAudioTrack && client.uid != null) {
      readTrack(client.uid, localAudioTrack);
    }
    remoteAudioTracks.forEach(function (track, uid) {
      readTrack(uid, track);
    });
    currentVolumeLevels = levels;
  }

  // 10 samples per second; Flutter reads this lightweight snapshot every 160ms.
  window.setInterval(sampleVolumeLevels, 100);

  function removeAudioUnlock() {
    if (!audioUnlockButton) return;
    audioUnlockButton.remove();
    audioUnlockButton = null;
  }

  function registerAudioEvents() {
    if (audioEventsRegistered || !window.AgoraRTC) return;
    audioEventsRegistered = true;
    window.AgoraRTC.on("autoplay-failed", showAudioUnlock);
    window.AgoraRTC.on("audio-context-state-changed", function (state) {
      console.info("[HappyLive Agora] audio context", state);
      if (state === "interrupted" || state === "suspended") {
        showAudioUnlock();
      } else if (state === "running") {
        removeAudioUnlock();
        playRemoteAudio();
      }
    });
  }

  function playRemoteAudio() {
    if (!client || speakerMuted) return;
    client.remoteUsers.forEach(function (user) {
      if (!user.audioTrack) return;
      try {
        const result = user.audioTrack.play();
        if (result && typeof result.catch === "function") {
          result.catch(function (error) {
            console.warn("[HappyLive Agora] remote audio playback blocked", error);
            showAudioUnlock();
          });
        }
      } catch (error) {
        console.warn("[HappyLive Agora] remote audio playback failed", error);
        showAudioUnlock();
      }
    });
  }

  function showAudioUnlock() {
    if (audioUnlockButton || !document.body) return;
    audioUnlockButton = document.createElement("button");
    audioUnlockButton.type = "button";
    audioUnlockButton.textContent = "اضغط لتفعيل صوت الغرفة";
    audioUnlockButton.setAttribute("aria-label", "تفعيل صوت الغرفة");
    audioUnlockButton.style.cssText = "position:fixed;z-index:2147483647;left:50%;bottom:26px;transform:translateX(-50%);padding:13px 20px;border:1px solid rgba(232,196,119,.7);border-radius:24px;background:linear-gradient(110deg,#3a2948,#17131f);color:#fff;font:700 14px system-ui;box-shadow:0 8px 28px #0008";
    audioUnlockButton.addEventListener("click", async function () {
      try {
        if (window.AgoraRTC && typeof window.AgoraRTC.resumeAudioContext === "function") {
          await window.AgoraRTC.resumeAudioContext();
        }
        playRemoteAudio();
        removeAudioUnlock();
      } catch (error) {
        console.warn("[HappyLive Agora] audio context resume failed", error);
        showAudioUnlock();
      }
    });
    document.body.appendChild(audioUnlockButton);
  }

  async function leaveCurrent() {
    remoteAudioTracks.clear();
    currentVolumeLevels = {};
    if (localAudioTrack) {
      try { localAudioTrack.stop(); localAudioTrack.close(); } catch (_) {}
      localAudioTrack = null;
      localTrackPublished = false;
    }
    if (client) {
      const oldClient = client;
      client = null;
      try { await oldClient.leave(); } catch (error) {
        console.warn("[HappyLive Agora] leave failed", error);
      }
    }
  }

  function waitForAgora(timeoutMs) {
    if (window.AgoraRTC) return Promise.resolve(window.AgoraRTC);
    return new Promise(function (resolve, reject) {
      let settled = false;
      const script = document.getElementById("happy-live-agora-sdk");
      const interval = window.setInterval(function () {
        if (window.AgoraRTC) finish(null, window.AgoraRTC);
      }, 50);
      const timeout = window.setTimeout(function () {
        finish(new Error("انتهت مهلة تحميل مكتبة الصوت. تحقق من الاتصال وحاول مجدداً."));
      }, timeoutMs || 15000);

      function finish(error, sdk) {
        if (settled) return;
        settled = true;
        window.clearInterval(interval);
        window.clearTimeout(timeout);
        if (script) script.removeEventListener("error", onError);
        if (error) reject(error);
        else resolve(sdk);
      }

      function onError() {
        finish(new Error("تعذر تحميل مكتبة Agora من خادم الصوت."));
      }

      if (script) script.addEventListener("error", onError, { once: true });
    });
  }

  async function join(appId, channel, token, uid, publish) {
    if (joining) throw new Error("اتصال الصوت قيد التجهيز");
    joining = true;
    try {
      const agora = await waitForAgora(15000);
      await leaveCurrent();
      const nextClient = agora.createClient({ mode: "live", codec: "vp8" });
      client = nextClient;

      registerAudioEvents();
      // The SDK volume-indicator event is emitted only about every two seconds.
      // Read each subscribed audio track directly so the room's speaking wave
      // responds continuously instead of flashing once per indicator event.

      nextClient.on("user-published", async function (user, mediaType) {
        try {
          await nextClient.subscribe(user, mediaType);
          if (mediaType === "audio" && user.audioTrack) {
            remoteAudioTracks.set(String(user.uid), user.audioTrack);
            if (speakerMuted) return;
            const playback = user.audioTrack.play();
            if (playback && typeof playback.catch === "function") {
              playback.catch(function (error) {
                console.warn("[HappyLive Agora] autoplay blocked", error);
                showAudioUnlock();
              });
            }
          }
        } catch (error) {
          console.error("[HappyLive Agora] subscribe failed", error);
        }
      });

      nextClient.on("user-unpublished", function (user, mediaType) {
        if (mediaType === "audio") remoteAudioTracks.delete(String(user.uid));
      });

      nextClient.on("connection-state-change", function (current, previous, reason) {
        console.info("[HappyLive Agora] connection", previous, "->", current, reason || "");
      });

      // Keep lightweight diagnostics so intermittent network degradation can
      // be distinguished from browser audio playback interruptions.
      nextClient.on("network-quality", function (stats) {
        const qualityNames = {
          0: "unknown", 1: "excellent", 2: "good", 3: "slightly-impaired",
          4: "not-smooth", 5: "very-poor", 6: "disconnected"
        };
        const uplink = Number(stats.uplinkNetworkQuality);
        const downlink = Number(stats.downlinkNetworkQuality);
        console.info("[HappyLive Agora] local network quality", {
          uplink,
          uplinkLabel: qualityNames[uplink] || "unknown",
          downlink,
          downlinkLabel: qualityNames[downlink] || "unknown"
        });
        try {
          const remoteQuality = nextClient.getRemoteNetworkQuality();
          if (remoteQuality && Object.keys(remoteQuality).length) {
            console.info("[HappyLive Agora] remote network quality", remoteQuality);
          }
        } catch (error) {
          console.debug("[HappyLive Agora] remote network quality unavailable", error);
        }
      });
      nextClient.on("exception", function (event) {
        console.warn("[HappyLive Agora] media exception", event);
      });

      // Set the role before joining so the server-issued co-host privileges
      // and the client role are aligned from the start of the session.
      // Keep the local participant in broadcaster role for the whole room session.
      // The initial token may be join-only; publishing is enabled after the
      // room Durable Object confirms a seat and the client renews its token.
      await nextClient.setClientRole("host");
      await nextClient.join(appId, channel, token, Number(uid));

      if (publish) {
        localAudioTrack = await window.AgoraRTC.createMicrophoneAudioTrack({
          // Voice-room speech profile: mono 32 kHz / 24 Kbps instead of the
          // default music profile, reducing uplink bandwidth per speaker.
          encoderConfig: "speech_standard",
          AEC: true,
          ANS: true,
          AGC: true
        });
        await nextClient.publish([localAudioTrack]);
        localTrackPublished = true;
      }

      // A participant may already be publishing when this client joins.
      for (const user of nextClient.remoteUsers) {
        if (user.hasAudio) {
          try {
            await nextClient.subscribe(user, "audio");
            if (user.audioTrack) {
              remoteAudioTracks.set(String(user.uid), user.audioTrack);
              if (!speakerMuted) user.audioTrack.play();
            }
          } catch (error) {
            console.warn("[HappyLive Agora] initial audio subscribe failed", error);
          }
        }
      }
      return true;
    } catch (error) {
      console.error("[HappyLive Agora] join failed", error);
      await leaveCurrent();
      throw error;
    } finally {
      joining = false;
    }
  }

  async function setPublishing(enabled, token) {
    if (!client) throw new Error("Agora room is not connected");
    if (enabled) {
      if (token) await client.renewToken(token);
      if (!localAudioTrack) {
        localAudioTrack = await window.AgoraRTC.createMicrophoneAudioTrack({
          encoderConfig: "speech_standard",
          AEC: true,
          ANS: true,
          AGC: true
        });
      }
      await localAudioTrack.setEnabled(true);
      if (!localTrackPublished) {
        await client.publish([localAudioTrack]);
        localTrackPublished = true;
      }
      return true;
    }
    if (localAudioTrack) {
      try {
        if (localTrackPublished) {
          await client.unpublish([localAudioTrack]);
          localTrackPublished = false;
        }
        await localAudioTrack.setEnabled(false);
        if (token) await client.renewToken(token);
      } catch (error) {
        console.warn("[HappyLive Agora] unpublish failed", error);
      }
    }
    return true;
  }

  async function setMuted(muted) {
    if (!localAudioTrack) return false;
    try {
      await localAudioTrack.setEnabled(!muted);
      return true;
    } catch (error) {
      console.warn("[HappyLive Agora] microphone mute change failed", error);
      return false;
    }
  }

  window.happyLiveAgora = {
    join: join,
    leave: leaveCurrent,
    setMuted: setMuted,
    setSpeakerMuted: async function (muted) {
      speakerMuted = !!muted;
      remoteAudioTracks.forEach(function (track) {
        try {
          if (speakerMuted) track.stop();
          else track.play();
        } catch (_) {}
      });
      if (!speakerMuted) playRemoteAudio();
      return true;
    },
    setPublishing: setPublishing,
    getVolumeLevels: function () { return JSON.stringify(currentVolumeLevels); },
    resumeAudio: async function () {
      if (window.AgoraRTC && typeof window.AgoraRTC.resumeAudioContext === "function") {
        await window.AgoraRTC.resumeAudioContext();
      }
      playRemoteAudio();
      return true;
    },
    isLoaded: function () { return !!window.AgoraRTC; },
    getVersion: function () { return window.AgoraRTC ? window.AgoraRTC.VERSION : null; }
  };
})();
