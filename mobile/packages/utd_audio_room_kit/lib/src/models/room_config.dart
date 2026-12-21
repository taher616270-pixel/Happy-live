import 'package:utd_stream_sdk/utd_stream_sdk.dart' show UTDForegroundServiceConfig;
import 'package:flutter/material.dart';

import '../controller/music_controller.dart';
import '../core/permission_prompt.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'room_action.dart';
import 'seat_layout.dart';
import 'seat_model.dart';
import 'slots.dart';

// Room configuration — the prebuilt live-audio-room config object
class UTDAudioRoomConfig {
  final bool showControlsBar;
  final bool showSeatNames;
  final bool enableMinimize;
  final bool turnOnMicrophoneWhenJoining;
  final bool useSpeakerWhenJoining;
  final int hostSeatIndex;

  /// Color tokens for the built-in default UI. Defaults to a dark theme so the
  /// (white) default content is visible without a custom background.
  final UTDRoomTheme theme;

  /// Strings for the built-in default UI. `null` => [UTDRoomStrings.en].
  final UTDRoomStrings? strings;

  /// When true (default) and no [backgroundWidget] is supplied, the room paints
  /// [theme]'s background color so default content is never white-on-white.
  final bool useDefaultBackground;

  /// NOT READ in 4.1.0: declared, and has no effect (a host who takes the seat gets the microphone through the seat take). Do not rely on it;
  /// it is to be removed or wired in a later version.
  final bool autoHostMic;

  /// How long a speaker invitation this room sends stays acceptable.
  ///
  /// The window is a product decision, not an engine constant — some apps want
  /// 60s, others 120s — so it is set here and applied to every invite the
  /// controller sends. The engine enforces it (a late accept is refused) and
  /// notifies both sides when it closes, so an unanswered invitation stops
  /// blocking the host and its dialog stops offering a button that can only
  /// fail. Clamped server-side to 10s..10min.
  ///
  /// `null` (default) = no expiry — the behaviour of every kit before 3.3.0,
  /// kept so upgrading changes nothing until the app opts in.
  final Duration? invitationTimeout;

  /// When true (default), after connecting the host is auto-seated on
  /// [hostSeatIndex] if that seat is still empty (backend-seat fallback).
  final bool autoSeatHost;

  /// Whether the default controls bar draws a word under each round button (default true: an icon alone is not enough). The bar is 74 dp
  /// high with the words and 60 dp without them.
  final bool showControlLabels;

  /// Buttons the app adds to the default controls bar or to its "More" sheet, without replacing the bar (a shop, a quality screen...).
  final List<UTDRoomAction> extraActions;

  /// Dev-tunable seat sizing/spacing (avatar ratio, horizontal & vertical
  /// spacing, absolute seat scale). Defaults to the kit's original look. The
  /// mounted room publishes this to [UTDSeatLayout.active] so every seat-size
  /// consumer reads the same values. See [UTDSeatLayout].
  final UTDSeatLayout seatLayout;

  // Custom section widgets — null = default, custom = replaces default
  final Widget? headerWidget;
  final Widget? messagesWidget;
  final Widget? controlsBarWidget;
  /// A section shown between the seats and the messages. Null = nothing.
  final Widget? sectionWidget;

  /// The name of [sectionWidget] before 3.15.0. Still honoured when
  /// [sectionWidget] is null. Use [sectionWidget] in new code.
  @Deprecated('Use sectionWidget. pkWidget is removed in 5.0.')
  final Widget? pkWidget;

  /// The widget the room actually shows in that slot.
  Widget? get effectiveSectionWidget => sectionWidget ?? pkWidget;
  final Widget? backgroundWidget;
  final Widget? foregroundWidget;

  // Custom builders for seats
  final Widget Function(SeatState seat, double size)? seatBuilder;
  final Widget Function(
    String userId,
    double size,
    Map<String, String> attributes,
    bool isMuted,
    int seatIndex,
    String userName,
  )?
  avatarBuilder;
  final Widget Function(int index, double size)? emptySeatBuilder;
  final Widget Function(int index, double size)? lockedSeatBuilder;

  // Slots (4.0): places where your app draws, each handed the member's data ([UTDMemberData.attributes] is whatever your app
  // published for that member). Every slot is optional; null keeps the default. See the "Slots" section of the README.

  /// Wraps the whole seat. [UTDSeatContainerSlotBuilder] receives the seat the kit would draw: return it inside your widget.
  final UTDSeatContainerSlotBuilder? seatContainerBuilder;

  /// A layer drawn OVER each seat (a frame, a badge). Decoration: it does not receive taps.
  final UTDSeatLayerSlotBuilder? seatFrontBuilder;

  /// A layer drawn UNDER each seat (a glow, a card). Decoration: it does not receive taps.
  final UTDSeatLayerSlotBuilder? seatBackBuilder;

  /// One chat line; return null to keep the default bubble. Receives the sender's data (their attributes).
  final UTDMessageSlotBuilder? messageBuilder;

  /// Called when the user presses and holds a chat line (not a system line) of the DEFAULT bubble: where an app puts "report this
  /// message" and "block this person" (app stores ask for both in any app with user-generated content).
  final void Function(UTDMessageSlotData message)? onMessageLongPress;

  /// One row of the member list; return null to keep the default row.
  final UTDMemberSlotBuilder? memberBuilder;

  /// A layer over the whole page (below the controls' own sheets, above the room).
  final UTDPageSlotBuilder? pageFrontBuilder;

  /// A layer under the whole page (the background).
  final UTDPageSlotBuilder? pageBackBuilder;

  /// The free area between the seats and the messages.
  final UTDPageSlotBuilder? emptyAreaBuilder;

  /// Every slot as one value.
  UTDRoomSlots get slots => UTDRoomSlots(
        seatContainer: seatContainerBuilder,
        seatFront: seatFrontBuilder,
        seatBack: seatBackBuilder,
        message: messageBuilder,
        member: memberBuilder,
        pageFront: pageFrontBuilder,
        pageBack: pageBackBuilder,
        emptyArea: emptyAreaBuilder,
      );

  /// The Android foreground service that keeps the microphone alive while the user speaks and the app is in the background
  /// (without one Android silences it). On by default for voice rooms; change the notification text and icon here, or pass
  /// `UTDForegroundServiceConfig.disabled` if your app runs its own foreground service. See the README, "Staying alive in the
  /// background".
  final UTDForegroundServiceConfig foregroundService;

  /// Shows a music-note button in the default controls bar, for a user who can speak, that switches the noise suppression between speech
  /// and music (a singing seat). Off by default. Without the button, `controller.mediaController.setVoiceMode` does the same.
  final bool showMusicModeButton;

  /// The app's own entries of the menu of a person in the member list (report, block...), shown after the kit's own moderation entries in the
  /// SAME menu (one "more" button per row, not two). Called with the person; an empty list (or null) adds nothing. The menu is for other
  /// people only (never for the local user).
  final List<UTDRoomAction> Function(UTDMemberData member)? memberMenuItems;

  /// Where leaving the room goes back to: the kit pops routes until this returns true. **Default (null): the first route of the app**, as
  /// before. An app whose room is opened from a list passes `(route) => route.settings.name == 'rooms'` (the name it gave that page) to land
  /// on the list. Used by the exit button, the exit sheet and the system back button.
  final bool Function(Route<dynamic> route)? exitPopUntil;
  /// The host's music player (Android): the app's own file chooser. It returns a path, a `content://` URI or an `http(s)://` URL, or null when
  /// the user chose nothing. **With it set, the host and the admins get a Music button (in More, and in the bar while a song is loaded)**;
  /// without it there is no music player in the room. Needs the media client that has `UtdmMusicPlayer`.
  final Future<String?> Function()? musicFilePicker;

  /// Your own music sheet. It gets the build context and the room's [UTDMusicController] (the state of the player and everything to drive it:
  /// `status`, `fileName`, `open`, `pick`, `togglePlay`, `stop`, `seekTo`, `setLocalVolume`, `setRoomVolume`, `setSendToAll`) and returns the widget
  /// that is shown in the bottom sheet when the host opens the music player. Null (the default) is the kit's own sheet. Only used where the music
  /// player is offered (see [musicFilePicker]); you choose the file yourself: call `music.pick(yourPicker)` or `music.open(path)`.
  final Widget Function(BuildContext context, UTDMusicController music)? musicSheetBuilder;

  // User attributes shared with other participants
  final Map<String, String> userInRoomAttributes;

  /// How the kit asks for the microphone (and, on Android, Bluetooth) permission when the user takes a seat. `null` (the
  /// default): the kit asks itself, as before. Pass your app's own requester (for example a function that queues every
  /// `permission.request()` of the app) so the kit's dialogs never run at the same time as yours. See
  /// [UTDPermissionRequester] and the README, "Permissions".
  final UTDPermissionRequester? requestPermission;

  const UTDAudioRoomConfig({
    this.showControlsBar = true,
    this.showSeatNames = true,
    this.enableMinimize = true,
    this.turnOnMicrophoneWhenJoining = false,
    this.invitationTimeout,
    this.useSpeakerWhenJoining = true,
    this.hostSeatIndex = 0,
    this.theme = const UTDRoomTheme(),
    this.strings,
    this.useDefaultBackground = true,
    this.autoHostMic = true,
    this.autoSeatHost = true,
    this.showControlLabels = true,
    this.extraActions = const [],
    this.seatLayout = UTDSeatLayout.defaults,
    this.headerWidget,
    this.messagesWidget,
    this.controlsBarWidget,
    this.sectionWidget,
    this.pkWidget,
    this.backgroundWidget,
    this.foregroundWidget,
    this.seatBuilder,
    this.avatarBuilder,
    this.emptySeatBuilder,
    this.lockedSeatBuilder,
    this.seatContainerBuilder,
    this.seatFrontBuilder,
    this.seatBackBuilder,
    this.messageBuilder,
    this.onMessageLongPress,
    this.memberBuilder,
    this.pageFrontBuilder,
    this.pageBackBuilder,
    this.emptyAreaBuilder,
    this.foregroundService = UTDForegroundServiceConfig.enabledDefault,
    this.showMusicModeButton = false,
    this.memberMenuItems,
    this.exitPopUntil,
    this.musicFilePicker,
    this.musicSheetBuilder,
    this.userInRoomAttributes = const {},
    this.requestPermission,
  });

  factory UTDAudioRoomConfig.host() =>
      const UTDAudioRoomConfig(turnOnMicrophoneWhenJoining: true);

  factory UTDAudioRoomConfig.audience() =>
      const UTDAudioRoomConfig(turnOnMicrophoneWhenJoining: false);

  /// Resolves the effective strings — the supplied [strings] or English defaults.
  /// The strings the room uses: [strings] when given; else Arabic when the app locale is Arabic (pass the [context]), else English.
  UTDRoomStrings resolveStrings([BuildContext? context]) =>
      strings ?? (context == null ? UTDRoomStrings.en() : UTDRoomStrings.forLocale(Localizations.localeOf(context)));
}
