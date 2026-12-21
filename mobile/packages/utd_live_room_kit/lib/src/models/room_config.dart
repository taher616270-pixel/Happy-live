import 'package:flutter/widgets.dart';
import 'package:utd_media_client/utd_media_client.dart'
    show VideoViewFit, TrackProcessor, VideoProcessorOptions;

import '../core/permission_prompt.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'video_quality.dart';

/// Configuration for [UTDLiveRoom].
///
/// A live room is a video room: the host's camera fills the screen (the host
/// video IS the background — there is no separate background layer or seat
/// grid), and up to [maxGuestTiles] invited guests appear as floating video
/// tiles on top.
class UTDLiveRoomConfig {
  // --- Shared room behaviour ---
  final bool showControlsBar;
  final bool enableMinimize;
  final bool useSpeakerWhenJoining;

  /// When true (default), a viewer that backgrounds the app stops receiving/
  /// decoding remote video while the screen is dark (battery/network saver).
  /// Audio keeps playing, publishing (host/guest camera) is unaffected, and
  /// OS Picture-in-Picture keeps its video. Video resumes instantly on return.
  final bool pauseVideoInBackground;

  /// When true (default is false: an app that upgrades keeps its behavior until it turns this on), closing the app for real (Android removes the task: the activity is destroyed and the lifecycle state is
  /// `detached`) takes the user out of the room at once: the leave frame goes out and, for a guest on the stage, the stage seat is
  /// released, so everyone sees the tile go without waiting about 20 seconds for the media server to notice the dead connection.
  /// The host only disconnects (the live is not ended by this; the engine's host-left window decides). Going to the background, a
  /// phone call, a locked screen, Picture-in-Picture and a weak network are NOT a close and never take the user out. Same name and
  /// meaning as `UTDAudioRoomConfig.leaveSeatOnAppKill`. Not guaranteed on iOS (the system may end the app without telling it).
  final bool leaveSeatOnAppKill;

  /// When true (default is false: an app that upgrades keeps its behavior until it turns this on), the media client's foreground service runs while the user PUBLISHES (the host, or a guest on the stage)
  /// and stops when he comes off the stage or the connection ends; a viewer has no service and no notification. Android 14+ needs it
  /// for the microphone and the camera to keep working in the background, and with it the kit can take the user out of the room at
  /// once when the app's task is removed. Leave it false if your app runs its own foreground service (and the media
  /// client's manifest entries are only needed when this is true, see its README).
  final bool foregroundWhilePublishing;

  /// When true (default is false: an app that upgrades keeps its behavior until it turns this on), switching the camera off while live
  /// only disables the video track and keeps the camera open, so switching it on again is immediate: no new camera session, no freeze of
  /// the screen (about 0.7 s on a mid-range phone with the default). The price: the camera stays open (and the system's camera indicator
  /// stays on) while the camera button shows "off". The host's preview before Go Live always works this way.
  final bool keepCameraOpenOnMute;

  /// The two lines of that service's notification (the system requires one). Default "Live" / "You are live".
  final String foregroundTitle;
  final String foregroundText;

  /// How long a "go live" invitation this room sends stays acceptable.
  ///
  /// The window is a product decision, not an engine constant — some apps want
  /// 60s, others 120s — so it is set here and applied to every invite the
  /// controller sends. The engine enforces it (a late accept is refused) and
  /// notifies both sides when it closes, so an unanswered invitation stops
  /// blocking the host and its dialog stops offering a button that can only
  /// fail. Clamped server-side to 10s..10min.
  ///
  /// `null` (default) = no expiry.
  final Duration? invitationTimeout;

  /// When false, the kit does NOT render its built-in centered "Go Live"
  /// button during the host self-preview — the app renders its own composer
  /// (title/cover/start) and triggers [UTDMediaController.goLive] itself.
  final bool showGoLiveButton;

  // --- Live (video) behaviour ---

  /// When true, the host publishes the camera immediately on connect instead of
  /// going through the self-preview → "Go Live" step. Default false (preview),
  /// per the locked product decision (self-preview → Go Live).
  final bool autoHostCamera;

  /// When true (default), the local camera starts on the front camera.
  final bool frontCameraOnJoin;

  /// When true (default), the LOCAL camera tile is mirrored (front-camera selfie
  /// view). Remote tiles are never force-mirrored.
  final bool mirrorLocalVideo;

  /// Video publish quality for the LOCAL camera (capture resolution + publish
  /// bitrate/framerate). Applies to the host self-preview → Go Live path and
  /// to guests going live. Default [UTDVideoQuality.hd] (720p). Applied at
  /// connect — changing it on an already-open room has no effect.
  final UTDVideoQuality videoQuality;

  /// Max simultaneous guest tiles (host excluded). The engine enforces the same
  /// cap server-side — this is the client gate.
  final int maxGuestTiles;

  /// How the host's full-bleed video is fitted. Default [VideoViewFit.cover].
  final VideoViewFit hostFit;

  /// How each floating guest tile's video is fitted. Default [VideoViewFit.cover].
  final VideoViewFit guestFit;

  /// Seat index that maps to the host tile (full-bleed). Always 0 for live.
  final int hostSeatIndex;

  // --- Theming ---
  final UTDRoomTheme theme;

  /// Strings for the built-in default UI. `null` => [UTDRoomStrings.en].
  final UTDRoomStrings? strings;

  // --- Section overrides (null = built-in default) ---
  final Widget? headerWidget;
  final Widget? messagesWidget;
  final Widget? controlsBarWidget;
  final Widget? foregroundWidget;

  // --- Tile builders (null = built-in default) ---
  /// Replaces the full-bleed host tile.
  final Widget Function(BuildContext context)? hostTileBuilder;

  /// Replaces a floating guest tile (by seat index 1..maxGuestTiles).
  final Widget Function(BuildContext context, int seatIndex)? guestTileBuilder;

  /// Optional overlay rendered at the BOTTOM of each guest tile (over the
  /// video) — the app uses it for the guest's name + per-stage contribution counter.
  /// Receives the guest's identity (user id).
  final Widget Function(BuildContext context, String identity)?
      guestTileFooterBuilder;

  /// Fired when the user taps the empty stage area (the full-bleed host
  /// video, outside any button/tile). The app uses it for TikTok-style
  /// tap-hearts. Buttons/chat/tiles keep winning their own taps — this only
  /// receives taps that reach the stage layer underneath the chrome.
  final void Function()? onStageTap;

  /// User attributes shared with other participants.
  final Map<String, String> userInRoomAttributes;

  // --- Video effects (beauty / filters) ---

  /// Builds a fresh the media engine video-effects processor for each local camera
  /// capture. `null` (default) = no effects, fully backward compatible.
  ///
  /// This is a FACTORY (not a shared instance) because the media engine *destroys* the
  /// processor on every `restartTrack` (camera flip / reconnect), so each
  /// capture needs its own instance. The kit attaches the result to the host
  /// self-preview ([UTDMediaController.startPreview]) and to the SDK's default
  /// camera options (reconnect / autoHostCamera / guest go-live).
  ///
  /// Typed against utd_media_client so the kit needs no dependency on an effects
  /// package. The kit passes the trusted, server-signed `entitled` flag (decoded
  /// from the join token's `videoEffects` claim) into the factory; forward it to
  /// the processor so effects run only when the customer has activated + paid:
  /// ```dart
  /// UTDLiveRoomConfig(
  ///   buildVideoProcessor: (entitled) =>
  ///       VideoEffectsProcessor.create(entitled: entitled),
  /// )
  /// ```
  final TrackProcessor<VideoProcessorOptions> Function(bool entitled)?
      buildVideoProcessor;

  /// When set, the default controls bar shows a beauty/filters button (sparkle
  /// icon) for publishing users and invokes this on tap. The kit stays
  /// decoupled from any effects package — the app opens its own picker here,
  /// typically the effects kit's sheet driven by the same processor instance
  /// the [buildVideoProcessor] factory returns:
  /// ```dart
  /// onEffectsTap: (context) =>
  ///     VideoEffectsSheet.show(context, processor: fx),
  /// ```
  /// `null` (default) = no button, fully backward compatible.
  final void Function(BuildContext context)? onEffectsTap;

  // --- PK battles ---

  /// PK-battle behaviour + prebuilt UI. `null` (default) disables the feature
  /// entirely: no split layout, no score bar, no invite dialogs — fully
  /// backward compatible. Supply a `const UTDPkConfig()` to turn it on. PK is
  /// free with live streaming: the server allows it for any project with the
  /// live_stream type enabled; this only controls the client rendering.
  final UTDPkConfig? pkConfig;

  /// How the kit asks for the microphone, Bluetooth (Android) and camera permissions (going on stage, starting the camera). `null` (the
  /// default): the kit asks itself, as before. Pass your app's own requester (for example a function that queues every
  /// `permission.request()` of the app) so the kit's dialogs never run at the same time as yours. See [UTDPermissionRequester] and the
  /// README, "Permissions".
  final UTDPermissionRequester? requestPermission;

  const UTDLiveRoomConfig({
    this.requestPermission,
    this.showControlsBar = true,
    this.enableMinimize = true,
    this.useSpeakerWhenJoining = true,
    this.pauseVideoInBackground = true,
    this.leaveSeatOnAppKill = false,
    this.foregroundWhilePublishing = false,
    this.keepCameraOpenOnMute = false,
    this.foregroundTitle = 'Live',
    this.foregroundText = 'You are live',
    this.invitationTimeout,
    this.showGoLiveButton = true,
    this.autoHostCamera = false,
    this.frontCameraOnJoin = true,
    this.mirrorLocalVideo = true,
    this.videoQuality = UTDVideoQuality.hd,
    this.maxGuestTiles = 3,
    this.hostFit = VideoViewFit.cover,
    this.guestFit = VideoViewFit.cover,
    this.hostSeatIndex = 0,
    this.theme = const UTDRoomTheme(),
    this.strings,
    this.headerWidget,
    this.messagesWidget,
    this.controlsBarWidget,
    this.foregroundWidget,
    this.hostTileBuilder,
    this.guestTileBuilder,
    this.guestTileFooterBuilder,
    this.onStageTap,
    this.userInRoomAttributes = const {},
    this.buildVideoProcessor,
    this.onEffectsTap,
    this.pkConfig,
  });

  /// Resolves the effective strings — the supplied [strings] or English defaults.
  UTDRoomStrings resolveStrings() => strings ?? UTDRoomStrings.en();
}

/// Where the battle's score bar is drawn, relative to the two host panes.
enum UTDPkScoreBarPosition { top, bottom }

/// Configuration for the prebuilt **PK battle** UI (split layout + score bar +
/// countdown + invite/accept dialogs). Pass one to
/// [UTDLiveRoomConfig.pkConfig] to turn the feature on; `null` keeps it off.
class UTDPkConfig {
  /// When true (default), the kit shows a modal invite dialog to the invited
  /// host on `_pk_invitation`. Set false to render your own from
  /// [UTDPkController.incomingInvite].
  final bool showIncomingInviteDialog;

  /// When true (default), the kit renders the built-in split-screen layout
  /// (both hosts side by side) + score bar + countdown while a battle is
  /// active. Set false to keep only the controller/state and render your own.
  final bool showBattleOverlay;

  /// When true (default), a terminal result flash (win/lose/draw) is shown for
  /// [resultDisplayDuration] when the battle ends.
  final bool showResult;

  /// How long the win/lose/draw result flash stays up before the overlay clears.
  final Duration resultDisplayDuration;

  /// Default battle length requested on invite when the caller doesn't pass one.
  /// The engine clamps to `30, 3600`; null lets the engine apply its default.
  final int? defaultDurationSeconds;

  /// What fills the screen BELOW the two battle panes.
  ///
  /// It used to be nothing at all, and that was a defect rather than a choice:
  /// the overlay sits above the room's video stage, so a transparent lower band
  /// let the host's own full-screen camera show through *underneath* the panes.
  /// The host appeared twice — once in their pane, once again full-screen as
  /// the chat's background — which is not a layout anybody asked for.
  ///
  /// Opaque black by default: it removes the duplicate and is the look these
  /// battles have everywhere else. The chat and controls beneath stay fully
  /// interactive — the backdrop paints but never takes a touch.
  ///
  /// `Color(0x00000000)` restores the old pass-through for an app that draws
  /// its own background there.
  final Color battleBackdrop;

  /// Share of the screen height the two panes take, as a fraction.
  ///
  /// The rest is the backdrop, with chat and controls over it. Clamped to
  /// `0.2, 0.9`: below that the panes stop being watchable, above it the chat
  /// has nowhere to live.
  final double paneHeightFraction;

  /// The two sides' colours on the score bar. Side A is the left pane.
  ///
  /// Defaults are the pink/blue every battle screen in this market uses, which
  /// is what makes the bar readable at a glance from across a room.
  final Color scoreColorA;
  final Color scoreColorB;

  /// The countdown pill over the seam. Off hides the clock entirely.
  final bool showTimer;

  /// The three biggest contributors on each side, under their host's pane.
  ///
  /// This is what makes the battle a competition rather than a scoreboard:
  /// the people paying for it are on screen, ranked, for the whole room to see.
  /// Rendered from the engine's `top_a` / `top_b`, so an integrator gets it
  /// without building anything — and turns it off here if their product does
  /// not want it.
  final bool showTopGifters;

  /// How many are shown per side. Three is what fits under a pane without
  /// crowding the name chip; the engine sends three.
  final int topGiftersCount;

  /// Where the score bar sits: above the two panes (default) or below them.
  ///
  /// Both are in use in this market and neither is more correct — it is a
  /// product decision, and it belongs to whoever owns the product.
  final UTDPkScoreBarPosition scoreBarPosition;

  /// Called when a viewer taps a host's face or name in the battle.
  ///
  /// The kit does not know what a profile looks like in your app, so it opens
  /// nothing: it hands you the identity and you decide. Null leaves the panes
  /// inert, exactly as before.
  final void Function(BuildContext context, String identity)? onHostTap;

  const UTDPkConfig({
    this.showIncomingInviteDialog = true,
    this.showBattleOverlay = true,
    this.showResult = true,
    this.resultDisplayDuration = const Duration(seconds: 5),
    this.defaultDurationSeconds,
    this.battleBackdrop = const Color(0xFF000000),
    this.paneHeightFraction = 5 / 12,
    this.scoreColorA = const Color(0xFFFF2D6F),
    this.scoreColorB = const Color(0xFF2BC8FF),
    this.showTimer = true,
    this.showTopGifters = true,
    this.topGiftersCount = 3,
    this.scoreBarPosition = UTDPkScoreBarPosition.top,
    this.onHostTap,
  });
}
