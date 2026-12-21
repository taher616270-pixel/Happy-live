import 'dart:developer' as developer;
import 'dart:async' show unawaited;
import 'dart:io' show Platform;

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:utd_media_client/utd_media_client.dart';
// Utdm does not re-export these from its public barrel, but the "in a call"
// behaviour is driven entirely from them, so we reach into the implementation
// to neutralise it. Pinned to the resolved utd_media_client (2.8.x) API.
// ignore: implementation_imports
import 'package:utd_media_client/src/support/native_audio.dart';
// ignore: implementation_imports
import 'package:utd_media_client/src/track/audio_management.dart';
import 'log.dart';

/// Configures the RTC engine so a live stream does NOT put the OS into
/// telephony / VoIP ("you're in a call") mode.
///
/// By default Utdm + WebRTC run the session in the platform's call profile:
///  * iOS  → `AVAudioSession` `playAndRecord` + mode `voiceChat`
///  * Android → `MODE_IN_COMMUNICATION` + the `voiceCall` stream
///
/// That profile is what makes the OS treat the app as being on a phone call:
/// earpiece-first routing, the volume buttons controlling *call* volume, the
/// system in-call indicator, other apps ducked/interrupted, and other apps
/// reporting "you're already in a call". A live stream's audience is watching
/// media — it must sound and route like media.
///
/// This applies the media/playback profile instead:
///  * `UtdmClient.initialize(mediaAudioProfile: true)` — makes Utdm's own
///    automatic Android connect path pick `AndroidAudioConfiguration.media`
///    (`MODE_NORMAL`, `music` stream) instead of `communication`, and keeps
///    WebRTC's software audio processing (AEC/NS/AGC) running on the mic, so
///    the broadcaster gets real echo cancellation instead of a raw microphone.
///  * A custom [onConfigureNativeAudio] — iOS re-applies its audio session on
///    every audio-track change; the default returns `voiceChat`/`videoChat`.
///    We override it: `playback` for viewers, `playAndRecord` + `videoChat`
///    (speaker, never `voiceChat` earpiece) only while actually publishing.
///
/// Idempotent and safe to call before every `Room` connect.
class UTDAudioMode {
  UTDAudioMode._();

  static Future<void>? _engineInit;

  static bool _installed = false;

  /// WebRTC field trials handed to the native engine when it is built (`Key/Value/`; only `UTD-` keys are passed). Set by the server's kill
  /// switches of the token answers (see [applyServerDisabledTrials]); the engine is built once.
  static String? fieldTrials;

  static final RegExp _disabledTrial = RegExp(r'^UTD-[A-Za-z0-9]{1,40}/Disabled/$');

  /// The valid kill switches of [raw] (the `disabled_trials` of the token answer's `audio_profile`): a list of strings, each EXACTLY
  /// `UTD-<Name>/Disabled/`, without repeats, at most 16. Anything else (another key, an `Enabled` value, extra pairs, a non-string, a
  /// non-list) is dropped: the server never gets to put another trial into the engine through this field.
  @visibleForTesting
  static List<String> sanitizeDisabledTrials(Object? raw) {
    if (raw is! List) return const [];
    final out = <String>[];
    for (final e in raw) {
      if (e is String && _disabledTrial.hasMatch(e) && !out.contains(e)) out.add(e);
      if (out.length >= 16) break;
    }
    return List<String>.unmodifiable(out);
  }

  /// [current] trials with every key of [disabled] forced to Disabled: an entry for the same key is removed, then the Disabled one is added.
  @visibleForTesting
  static String mergeDisabledTrials(String current, List<String> disabled) {
    var out = current;
    for (final d in disabled) {
      final name = d.substring(0, d.indexOf('/'));
      out = out.replaceAll(RegExp('${RegExp.escape(name)}/[^/]*/'), '');
      out = '$out$d';
    }
    return out;
  }

  // The server's kill switches of the LATEST token answer are kept on the device, so an engine that is built before any token (the first room of
  // a session that starts with the app, a kit that builds it at start-up) still gets them: the lock then starts the next time the app is opened.
  static const String _disabledTrialsPrefsKey = 'utd_disabled_trials';

  /// The kill switches of the latest token answer of THIS process, or null when no answer was seen yet (then the stored list is the source).
  static List<String>? _serverDisabled;

  /// True from the moment the engine's options are read: nothing put into [fieldTrials] after it can reach the engine.
  static bool _trialsFrozen = false;

  /// Test seam: forgets what this process knows about the server's kill switches.
  @visibleForTesting
  static void debugResetServerTrials() {
    _serverDisabled = null;
    _trialsFrozen = false;
  }

  static Future<List<String>> _storedDisabled() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      return sanitizeDisabledTrials(prefs.getStringList(_disabledTrialsPrefsKey));
    } catch (_) {
      return const [];
    }
  }

  static void _storeDisabled(List<String> list) {
    unawaited(() async {
      try {
        final prefs = await SharedPreferences.getInstance();
        if (list.isEmpty) {
          await prefs.remove(_disabledTrialsPrefsKey);
        } else {
          await prefs.setStringList(_disabledTrialsPrefsKey, list);
        }
      } catch (_) {
        // the next answer stores it again
      }
    }());
  }

  /// Puts the kill switches of a token answer ([list], already sanitized) into the field trials if the engine's options are still open, and
  /// keeps them for the next engine build. An empty list clears what was kept. True when they went into [fieldTrials].
  static bool _noteServerDisabled(List<String> list) {
    _serverDisabled = list;
    _storeDisabled(list);
    if (list.isEmpty || _trialsFrozen) return false;
    fieldTrials = mergeDisabledTrials(fieldTrials ?? '', list);
    return true;
  }

  /// Call right before the engine is built (it is built once): when no token answer of this process came first, the kill switches kept from the
  /// last answer go into [fieldTrials], then the options are frozen. A later answer changes nothing for this process.
  @visibleForTesting
  static Future<void> prepareFieldTrials() async {
    if (_serverDisabled == null) {
      final stored = await _storedDisabled();
      if (stored.isNotEmpty && !_trialsFrozen) fieldTrials = mergeDisabledTrials(fieldTrials ?? '', stored);
    }
    _trialsFrozen = true;
  }

  /// Puts the server's kill switches (`audio_profile.disabled_trials` of EVERY token answer: join, renew, redial) into the field trials before
  /// the audio engine is built (it is built once; later answers change nothing for this process but are kept for the next one). They beat any
  /// default or `Enabled` value of the same key, the noise suppression of the device profile included. [audioProfile] is the raw
  /// `audio_profile` map of the answer, or null when it has none (which clears the kept list).
  static bool applyServerDisabledTrials(Map<String, dynamic>? audioProfile) =>
      _noteServerDisabled(sanitizeDisabledTrials(audioProfile?['disabled_trials']));


  /// Installs the media-mode overrides. Call once, before the room connects.
  static void enableMediaMode() {
    // The media profile is a MOBILE concern (Android audio mode / iOS audio
    // session). On any other platform — including the plain Dart test
    // environment, where constructing a controller now reaches this — the
    // Hardware chain below would touch platform channels that do not exist.
    if (kIsWeb || (!Platform.isAndroid && !Platform.isIOS)) {
      _installed = true;
      return;
    }
    // Must be the FIRST call that touches the WebRTC engine: the native
    // options only apply on the engine's one-time initialization.
    //
    _engineInit ??= Future<void>(() async {
      await prepareFieldTrials();
      _aecPath = 'software';
      return UtdmClient.initialize(
        mediaAudioProfile: true,
        fieldTrials: fieldTrials,
      );
    }).catchError((Object e) {
      utdLog(() => '[UTDAudioMode] engine initialize failed: $e');
    });

    // iOS: replace Utdm's call-mode audio-session recipe with a media one.
    onConfigureNativeAudio = _mediaNativeAudioConfiguration;

    // Prefer the loudspeaker (media apps default to speaker, not earpiece).
    // Chained after the engine init so touching Hardware cannot race the
    // native initialization options. Guarded — never let a routing hiccup
    // block a room connect.
    _engineInit!.then((_) {
      // The engine is up (or failed): find out whether the profile this whole
      // class depends on actually reached it, and say so where production can
      // see it. Everything below is best-effort routing; this is the contract.
      _recordEngineAudioProfile();
      Hardware.instance.setSpeakerphoneOn(true).catchError((Object e) {
        utdLog(() => '[UTDAudioMode] setSpeakerphoneOn failed: $e');
      });
    });

    _installed = true;
  }

  /// Test seam: sets the two facts the quality report reads, so a test can see them reach the wire.
  @visibleForTesting
  static void debugSet({String? aecPath, bool? engineAudioProfileIsMedia}) {
    _aecPath = aecPath;
    _engineAudioProfileIsMedia = engineAudioProfileIsMedia;
  }

  /// Which echo canceller this process runs: always `software` (UTD Stream's own, on every handset since the media client 2.12.0 line).
  /// Reported with every quality sample (`audio.aec_path`); null before the engine initialization resolves.
  static String? get aecPath => _aecPath;
  static String? _aecPath;

  /// Whether [enableMediaMode] has been applied in this isolate.
  static bool get isInstalled => _installed;

  /// Whether the native media engine actually came up on the media audio
  /// profile. `null` until [enableMediaMode]'s engine initialization resolves,
  /// and on desktop/web, where there is no profile to apply.
  ///
  /// The engine is built ONCE per process. If anything touched WebRTC before
  /// this kit — another room/call SDK, a video renderer, a device enumeration,
  /// a speakerphone toggle at app start — the profile requested here is
  /// silently dropped and NOTHING later repairs it: the room behaves as a
  /// phone call, listeners get earpiece routing, and other apps report the
  /// user as busy on a call. That failure used to be visible only in a debug
  /// console. Read this, or [onAudioProfileResolved], and report it.
  static bool? get engineAudioProfileIsMedia => _engineAudioProfileIsMedia;
  static bool? _engineAudioProfileIsMedia;

  /// Called once with the answer above as soon as the engine initialization
  /// resolves. Set it before the first room connect to forward the result to
  /// crash/analytics reporting — a `false` here explains an entire class of
  /// "audio is wrong on this device" reports that otherwise look random.
  static void Function(bool isMedia)? onAudioProfileResolved;

  static void _recordEngineAudioProfile() {
    if (_engineAudioProfileIsMedia != null) return;
    final isMedia = UtdmClient.engineHasMediaAudioProfile;
    _engineAudioProfileIsMedia = isMedia;
    if (!isMedia) {
      // Deliberately NOT utdLog: that is compiled out of release builds, and
      // this is the one condition a customer must be able to see in a
      // production log.
      developer.log(
        'media audio profile NOT applied — the WebRTC engine was already '
        'initialized before UTDAudioMode.enableMediaMode(). The session will '
        'behave as a phone call (earpiece routing, other apps blocked from '
        'the microphone) and no later call can repair it: whatever touches '
        'WebRTC first in this app must run AFTER the room kit.',
        name: 'UTDAudioMode',
        level: 1000, // SEVERE
      );
    }
    try {
      onAudioProfileResolved?.call(isMedia);
    } catch (e) {
      utdLog(() => '[UTDAudioMode] onAudioProfileResolved threw: $e');
    }
  }

  /// Re-applies THIS class's recipe for whatever the audio session is doing
  /// right now (iOS only; a no-op elsewhere).
  ///
  /// The engine applies [onConfigureNativeAudio] on audio-track-state changes.
  /// Anything that needs the session re-asserted between those changes — a
  /// route change, an app-side "use the speaker" call — must come back through
  /// here. It must NOT reach for `Helper.setSpeakerphoneOn*`: those talk to the
  /// AVAudioSession directly with WebRTC's own call profile
  /// (`playAndRecord` + `voiceChat`) and silently replace everything this class
  /// sets up — earpiece routing at call volume for a media stream, and a
  /// session a permissionless viewer cannot even activate.
  static Future<void> reapplyNativeAudio() async {
    if (kIsWeb || !Platform.isIOS) return;
    try {
      // Hardware.setSpeakerphoneOn is the SDK's public route to the same
      // place: on iOS it resolves [onConfigureNativeAudio] for the current
      // track state — our recipe — and applies it. `forceSpeakerOutput` stays
      // false on purpose: it would add `defaultToSpeaker`, which AVAudioSession
      // only accepts on `playAndRecord`, so on a viewer's `playback` session
      // setCategory would throw and leave the session unconfigured.
      await Hardware.instance.setSpeakerphoneOn(true);
    } catch (e) {
      utdLog(() => '[UTDAudioMode] reapplyNativeAudio failed: $e');
    }
  }

  /// The session recipe [enableMediaMode] installs, readable without touching
  /// the platform channels — so the contract it encodes (a viewer is never
  /// put on a recording session; a broadcaster never on the telephony mode)
  /// can be asserted directly.
  @visibleForTesting
  static Future<NativeAudioConfiguration> recipeFor(AudioTrackState state) =>
      _mediaNativeAudioConfiguration(state);

  /// Media-oriented replacement for Utdm's default iOS audio-session recipe.
  ///
  /// Mirrors the SDK's own signature so it slots into [onConfigureNativeAudio].
  static Future<NativeAudioConfiguration> _mediaNativeAudioConfiguration(
    AudioTrackState state,
  ) async {
    switch (state) {
      case AudioTrackState.none:
        // Nothing playing/recording — a pure ambient/playback session that
        // mixes with other apps and never claims the mic.
        return NativeAudioConfiguration(
          appleAudioCategory: AppleAudioCategory.playback,
          appleAudioCategoryOptions: {
            AppleAudioCategoryOption.mixWithOthers,
          },
          appleAudioMode: AppleAudioMode.moviePlayback,
        );
      case AudioTrackState.remoteOnly:
        // Viewer: only watching the stream. Pure playback → media volume,
        // speaker/BT routing, no "in call" state, does not seize the mic.
        //
        // The options set is EMPTY and must stay explicit: AVAudioSession only
        // accepts allowBluetoothA2DP/allowAirPlay on `playAndRecord` — on
        // `playback` (iOS 26 enforces this) setCategory throws -50 and
        // discards the WHOLE configuration, leaving the session unconfigured
        // and inactive: audio arrives and none of it plays. On playback,
        // A2DP/AirPlay route implicitly — requesting them is not just fatal,
        // it is redundant. Empty (not omitted) so WebRTC's own
        // playAndRecord-only defaults cannot leak into the playback session.
        return NativeAudioConfiguration(
          appleAudioCategory: AppleAudioCategory.playback,
          appleAudioCategoryOptions: <AppleAudioCategoryOption>{},
          appleAudioMode: AppleAudioMode.moviePlayback,
        );
      case AudioTrackState.localOnly:
      case AudioTrackState.localAndRemote:
        // Broadcaster / co-publisher: the mic must record, so a record-capable
        // category is unavoidable — but use `videoChat` (speaker-routed)
        // rather than `voiceChat` (earpiece), which keeps the session out of
        // the pure telephony profile while still capturing audio.
        return NativeAudioConfiguration(
          appleAudioCategory: AppleAudioCategory.playAndRecord,
          appleAudioCategoryOptions: {
            AppleAudioCategoryOption.allowBluetooth,
            AppleAudioCategoryOption.allowBluetoothA2DP,
            AppleAudioCategoryOption.allowAirPlay,
            AppleAudioCategoryOption.defaultToSpeaker,
          },
          appleAudioMode: AppleAudioMode.videoChat,
        );
    }
  }
}
