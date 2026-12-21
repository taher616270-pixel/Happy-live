import 'dart:async';
import 'dart:developer' as developer;

import 'package:flutter/material.dart';
import 'package:utd_media_client/utd_media_client.dart' show VideoViewFit, VideoViewMirrorMode, VideoTrackRenderer;

import '../controller/pk_controller.dart';
import '../controller/utd_room_controller.dart';
import '../models/pk_battle_model.dart';
import '../models/room_config.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';

/// The share of the screen height the two host panes occupy, as an integer
/// flex weight out of 1000.
///
/// Both the overlay and [UTDPkBackdrop] lay out against it, and they sit in
/// DIFFERENT layers of the room Stack — so if they ever disagreed the backdrop
/// would show a seam under the panes, or eat a strip of the chat. One function,
/// read by both. Clamped: below 0.2 the panes stop being watchable, above 0.9
/// the chat has nowhere to live.
int pkPaneFlex(UTDPkConfig config) =>
    (config.paneHeightFraction.clamp(0.2, 0.9) * 1000).round();

/// How many whole seconds the start countdown still has to show, or null once
/// it is over (and before the battle starts).
///
/// 3 → 2 → 1 → GO, one second each, anchored on the engine's `started_at` and
/// NOT on when this device happened to render the battle. Both phones count the
/// same numbers at the same instants that way; a locally-started timer drifts
/// by however long the two devices' data messages differed, which is exactly
/// the moment the two audiences are comparing screens.
///
/// Returns 3, 2, 1, or 0 — where 0 is the GO beat. Null before `started_at`
/// exists (the battle has not begun) and after the fourth second.
int? pkCountdownStep({required DateTime? startedAt, required DateTime now}) {
  if (startedAt == null) return null;
  final elapsedMs = now.difference(startedAt).inMilliseconds;
  // A clock skew that puts `now` before the start must not freeze the count on
  // "3" forever; treat anything at or before the start as the first beat.
  if (elapsedMs >= 4000) return null;
  if (elapsedMs < 0) return 3;
  return 3 - (elapsedMs ~/ 1000);
}

/// The black band painted BELOW the two host panes during a battle.
///
/// It exists because the overlay sits above the room's video stage: without it
/// the host's own full-screen camera showed through under the panes and the
/// host appeared twice, once in their pane and again as the chat's background.
///
/// It is a SEPARATE widget, and that is the whole point. It used to be painted
/// by the overlay itself, wrapped in an `IgnorePointer` — which lets a touch
/// through but does not let a pixel through. The chat, the contribution rail and the
/// controls bar live below the overlay in the room Stack, so the band covered
/// all three: during a battle nobody could see the chat, and nobody could find
/// the contribution button. Contributions are the entire revenue of a battle, and they were
/// being sent, if at all, by memory.
///
/// So the band moved DOWN a layer instead: mount it above the video stage and
/// BELOW the chrome, and the chat and controls paint over it as they always
/// did. `IgnorePointer` stays, for a different reason — the stage under it
/// takes taps (tap-hearts) and the band must not swallow them.
class UTDPkBackdrop extends StatefulWidget {
  final UTDRoomController controller;
  final UTDPkConfig config;

  const UTDPkBackdrop({
    super.key,
    required this.controller,
    required this.config,
  });

  @override
  State<UTDPkBackdrop> createState() => _UTDPkBackdropState();
}

class _UTDPkBackdropState extends State<UTDPkBackdrop> {
  UTDPkController? get _pk => widget.controller.pkController;

  /// How many backdrops are mounted right now, across the app.
  ///
  /// An app that composes its own room screen mounts the overlay and can
  /// simply not mount this — and then a battle silently plays over the room's
  /// own full-screen video again, which is the bug this widget exists to fix.
  /// The overlay checks this and says so where a release build can see it.
  static int _mountedCount = 0;

  @override
  void dispose() {
    _pk?.battle.removeListener(_onChanged);
    _mountedCount--;
    super.dispose();
  }

  void _onChanged() {
    if (mounted) setState(() {});
  }

  @override
  void initState() {
    super.initState();
    _pk?.battle.addListener(_onChanged);
    _mountedCount++;
  }

  @override
  Widget build(BuildContext context) {
    final b = _pk?.battle.value;
    if (!widget.config.showBattleOverlay ||
        b == null ||
        b.status != UTDPkStatus.active) {
      return const SizedBox.shrink();
    }
    // The WHOLE screen, not just the band under the panes. A battle replaces
    // the room's video: the host's own full-screen camera must not show above
    // the panes either, which is where it kept appearing as a third copy of
    // the same face. The panes paint over this from the layer above, and the
    // chat, the contribution rail and the controls bar paint over it from the layers
    // in between — which is the entire reason this is its own widget.
    return IgnorePointer(
      child: ColoredBox(color: widget.config.battleBackdrop),
    );
  }
}

/// Whether a [UTDPkBackdrop] is mounted anywhere in this app right now.
bool get utdPkBackdropIsMounted => _UTDPkBackdropState._mountedCount > 0;

/// Prebuilt PK-battle overlay: the split-screen layout (both hosts side by
/// side), the score bar, the countdown, and the terminal win/lose/draw flash.
///
/// It binds to [UTDRoomController.pkController]'s [UTDPkController.battle] and
/// paints nothing until a battle is `active` (or, briefly, terminal when
/// [UTDPkConfig.showResult] is set). Because a host dual-publishes into the
/// opponent's room under their OWN identity, BOTH hosts resolve as ordinary
/// tracks in every participant's local room — so each side is just
/// `controller.cameraTrackFor(hostIdentity)`. No cross-room rendering.
///
/// Drop it into the room Stack ABOVE the video stage and BELOW the chrome; it is
/// hit-test transparent except for the small End-PK control the participating
/// hosts see.
/// Where the divider sits, as side A's share of the bar.
///
/// Not the raw ratio. `scoreA / total` is a wipeout at the first contribution: one
/// point against zero is 100%, and the old clamp turned that into 92/8 — a bar
/// slammed against the edge because ONE person sent ONE contribution. An integrator
/// photographed exactly that and read it as the divider being broken, because
/// visually it is indistinguishable from a battle already lost.
///
/// So the share is pulled toward the centre while the totals are small and
/// earns its position as they grow: each side starts with [_kScorePrior]
/// phantom points, which decay in influence as the real score rises. 0-0 is
/// dead centre; 1-0 leans; 50-0 is as decisive as it should be.
@visibleForTesting
double scoreFraction(int scoreA, int scoreB) {
  final a = scoreA < 0 ? 0 : scoreA;
  final b = scoreB < 0 ? 0 : scoreB;
  final frac = (a + _kScorePrior) / (a + b + 2 * _kScorePrior);
  // The losing colour must stay visible: a bar that reaches the edge reads as
  // broken rather than decisive.
  return frac.clamp(0.08, 0.92);
}

/// Phantom points per side. Three is enough that a single contribution nudges rather
/// than slams, and small enough that a real lead of a dozen points still reads
/// as a real lead.
const int _kScorePrior = 3;

class UTDPkBattleOverlay extends StatefulWidget {
  final UTDRoomController controller;
  final UTDPkConfig config;
  final UTDRoomTheme theme;
  final UTDRoomStrings strings;

  const UTDPkBattleOverlay({
    super.key,
    required this.controller,
    required this.config,
    required this.theme,
    required this.strings,
  });

  @override
  State<UTDPkBattleOverlay> createState() => _UTDPkBattleOverlayState();
}

class _UTDPkBattleOverlayState extends State<UTDPkBattleOverlay> {
  /// 1Hz tick so the countdown re-renders while a battle is active.
  Timer? _ticker;

  /// The battle id whose terminal result is currently being flashed, so the
  /// flash shows once and then clears itself.
  String? _resultShownFor;

  /// Battles whose flash has already run and must never run again. Without it
  /// the badge reappears on every rebuild, for ever.
  String? _resultDoneFor;
  Timer? _resultTimer;

  UTDPkController? get _pk => widget.controller.pkController;

  @override
  void initState() {
    super.initState();
    _pk?.battle.addListener(_onBattleChanged);
    _syncTicker(_pk?.battle.value);
  }

  @override
  void dispose() {
    _pk?.battle.removeListener(_onBattleChanged);
    _ticker?.cancel();
    _resultTimer?.cancel();
    super.dispose();
  }

  void _onBattleChanged() {
    final b = _pk?.battle.value;
    _syncTicker(b);
    if (mounted) setState(() {});
  }

  void _syncTicker(UTDPkBattle? b) {
    if (b?.status == UTDPkStatus.active) {
      // 200ms, not 1s: the start countdown changes on second boundaries that
      // have nothing to do with when this widget mounted, so a 1Hz tick would
      // show "2" for anywhere up to a second after the engine's clock said 1.
      // The cost is four extra rebuilds a second of one small subtree.
      _ticker ??= Timer.periodic(const Duration(milliseconds: 200), (_) {
        if (mounted) setState(() {});
      });
    } else {
      _ticker?.cancel();
      _ticker = null;
    }
  }

  @override
  Widget build(BuildContext context) {
    final pk = _pk;
    if (pk == null || !widget.config.showBattleOverlay) {
      return const SizedBox.shrink();
    }
    final b = pk.battle.value;
    if (b == null) return const SizedBox.shrink();

    if (b.status == UTDPkStatus.active) {
      return _buildActive(b);
    }

    // Terminal: flash the result ONCE, then clear it for good.
    //
    // "For good" is the whole fix. The clear used to write a sentinel into the
    // same field that decides whether to start the flash — so the next rebuild
    // with the same ended battle read "not shown yet", re-armed the timer and
    // showed the badge again. Any rebuild at all did it: a participant joining,
    // a seat changing, the parent repainting. A "Draw" badge stayed on both
    // devices after the battle was over and the panes were gone, which is how
    // an integrator reported it.
    //
    // Two fields, because they answer two different questions: which battle is
    // being shown, and which battles are finished with.
    if (widget.config.showResult && b.status == UTDPkStatus.ended) {
      if (_resultDoneFor != b.battleId && _resultShownFor != b.battleId) {
        _resultShownFor = b.battleId;
        _resultTimer?.cancel();
        _resultTimer = Timer(widget.config.resultDisplayDuration, () {
          if (!mounted) return;
          setState(() {
            _resultDoneFor = b.battleId;
            _resultShownFor = null;
          });
        });
      }
      if (_resultShownFor == b.battleId) return _buildResult(b);
    }
    return const SizedBox.shrink();
  }

  // --- Active battle: split layout + score bar + countdown ---

  Widget _buildActive(UTDPkBattle b) {
    final remaining = b.remainingSeconds() ?? 0;
    final countdown =
        pkCountdownStep(startedAt: b.startedAt, now: DateTime.now().toUtc());
    _warnIfNoBackdrop(b.battleId);

    // NOT Positioned: the overlay is already mounted inside Positioned.fill in
    // the room Stack — a second Positioned here would be a competing
    // ParentDataWidget on the same RenderObject (framework error the moment a
    // battle activates). SizedBox.expand fills the given bounds instead.
    // Integer flex weights out of 1000 so the fraction is honoured exactly
    // without a LayoutBuilder — shared with [UTDPkBackdrop], which paints the
    // band below on a lower layer.
    final paneFlex = pkPaneFlex(widget.config);

    return SizedBox.expand(
      child: Column(
        children: [
          // The split video occupies the top band; the rest of the screen is
          // the backdrop, with chat + controls over it (the split is a
          // live-stream banner, not a full takeover).
          Expanded(
            flex: paneFlex,
            child: SafeArea(
              bottom: false,
              child: Padding(
                padding: const EdgeInsets.only(top: 56),
                child: Column(
                  children: [
                    // Above the videos by default — it is the first thing a
                    // viewer who just arrived has to read, and it has to be
                    // readable without looking for it. Below is equally in use
                    // in this market, so it is the app's call, not ours.
                    if (widget.config.scoreBarPosition ==
                        UTDPkScoreBarPosition.top)
                      _scoreBar(b),
                    Expanded(
                      child: Stack(
                        children: [
                          Row(
                            children: [
                              Expanded(child: _hostPane(b, side: 'a')),
                              const SizedBox(width: 2),
                              Expanded(child: _hostPane(b, side: 'b')),
                            ],
                          ),
                          // The clock, over the seam at the top — where both
                          // audiences look without either pane losing a face.
                          if (widget.config.showTimer)
                            Positioned(
                              top: 8,
                              left: 0,
                              right: 0,
                              child: Center(child: _timerPill(remaining)),
                            ),
                    // Seam center: the start countdown, then nothing.
                    //
                    // 3 · 2 · 1 · GO where the VS badge used to sit, and both
                    // it and the badge are gone once the count ends — the
                    // badge marked a seam the two panes already draw, and it
                    // sat on the seam for the whole battle covering the point
                    // the two videos meet.
                          if (countdown != null)
                            Positioned.fill(
                              child: IgnorePointer(
                                child: Center(
                                  child: _CountdownGlyph(
                                    step: countdown,
                                    goLabel: widget.strings.pkGo,
                                  ),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                    if (widget.config.scoreBarPosition ==
                        UTDPkScoreBarPosition.bottom)
                      _scoreBar(b),
                    // Who is paying for this side's score, ranked, directly
                    // under their host. Nothing renders until the engine sends
                    // contributors, so this costs an integrator who never
                    // reports them exactly nothing.
                    if (widget.config.showTopGifters &&
                        (b.topA.isNotEmpty || b.topB.isNotEmpty))
                      _giftersRow(b),
                  ],
                ),
              ),
            ),
          ),
          // Below the panes: NOTHING, deliberately.
          //
          // The black band is painted by [UTDPkBackdrop] a layer down, under
          // the chat and the controls bar. Painting it here covered both: for
          // the length of a battle the room had no visible chat and no visible
          // contribution button, and contributions are what a battle is for. Leave this band
          // empty and untouchable so everything the room already puts here
          // stays visible and stays tappable.
          //
          // The host's End control is not here either — it belongs on the
          // controls bar, in the same row as every other room control.
          Expanded(flex: 1000 - paneFlex, child: const SizedBox.shrink()),
        ],
      ),
    );
  }

  /// Says — once per battle, in a way a release build still prints — that the
  /// black backdrop is not mounted.
  ///
  /// An app that composes its own room screen mounts this overlay and can
  /// simply never mount [UTDPkBackdrop]. Nothing breaks loudly: the panes
  /// render, and the room's own full-screen video keeps playing underneath
  /// them, so the host appears twice and the viewer sees a battle floating on
  /// top of an unrelated video. That is exactly what a live build showed on
  /// 2026-09-20, and it looked like a regression in the overlay rather than a
  /// missing layer in the host app.
  String? _warnedFor;

  void _warnIfNoBackdrop(String battleId) {
    if (utdPkBackdropIsMounted || _warnedFor == battleId) return;
    _warnedFor = battleId;
    // Deliberately NOT utdLog: that is compiled out of release builds, and an
    // integrator hits this in a release build on a real device.
    developer.log(
      'UTDPkBattleOverlay is mounted but UTDPkBackdrop is not. During a battle '
      'the room video will keep playing behind the two panes — the host will '
      'appear twice. Mount UTDPkBackdrop(controller: ..., config: ...) in your '
      'room Stack ABOVE the video stage and BELOW the chat / contribution rail / '
      'controls bar. UTDLiveRoom does this for you.',
      name: 'UTDPkBattleOverlay',
      level: 1000, // SEVERE
    );
  }

  Widget _hostPane(UTDPkBattle b, {required String side}) {
    final identity = side == 'a' ? b.hostA : b.hostB;
    final name = side == 'a' ? b.hostAName : b.hostBName;
    final track = widget.controller.cameraTrackFor(identity);
    final cameraOn = widget.controller.cameraOnFor(identity);
    final isLocal = identity == widget.controller.localIdentity;

    // The battle's own avatar first: the OPPONENT is in another room, so the
    // local participant list has no entry for them and the lookup below
    // returns null for half of every battle.
    final avatarUrl = side == 'a' ? b.hostAAvatar : b.hostBAvatar;
    final avatar = _avatarProvider(identity, url: avatarUrl);
    final Widget content = (cameraOn && track != null)
        ? VideoTrackRenderer(
            track,
            fit: VideoViewFit.cover,
            mirrorMode:
                isLocal ? VideoViewMirrorMode.mirror : VideoViewMirrorMode.off,
          )
        : ColoredBox(
            color: widget.theme.background,
            child: Center(
              child: CircleAvatar(
                radius: 34,
                backgroundColor: widget.theme.surface,
                backgroundImage: avatar,
                // A dead avatar URL must degrade to initials, not surface an
                // unhandled image-stream exception mid-battle.
                onBackgroundImageError: avatar == null ? null : (_, __) {},
                child: avatar == null
                    ? _initialsOrIcon(name)
                    : null,
              ),
            ),
          );

    final onTap = widget.config.onHostTap;
    return Stack(
      fit: StackFit.expand,
      children: [
        // The whole pane is the target, not just the name: on a phone, a face
        // is what a viewer aims at. It only exists when the app asked for it,
        // so a pane stays inert (and passes taps to whatever is underneath)
        // for everyone else.
        if (onTap == null)
          content
        else
          GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () => onTap(context, identity),
            child: content,
          ),
        // Name chip bottom-start — omitted entirely when the engine sent no
        // name, rather than drawing an empty pill.
        if (name.trim().isNotEmpty)
          Positioned(
            left: 6,
            bottom: 6,
            // Bounded and opaque enough to read over live video. It was a 60%
            // black pill with no width limit: names washed out over the bright
            // half of a camera frame, and a long one ran off the pane.
            child: Container(
              constraints: const BoxConstraints(maxWidth: 140),
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
              decoration: BoxDecoration(
                color: const Color(0xCC000000),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Text(
                name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  shadows: [Shadow(color: Color(0xCC000000), blurRadius: 3)],
                ),
              ),
            ),
          ),
      ],
    );
  }

  /// The bar every viewer reads first: one side's colour against the other's,
  /// with the boundary sitting exactly where the scores sit.
  ///
  /// It ANIMATES to a new split rather than jumping. A contribution that moves the line
  /// is the whole drama of a battle, and a hard cut reads as a glitch — the eye
  /// registers a position, not a change. 450ms is long enough to see and short
  /// enough that a burst of contributions still feels immediate.
  Widget _scoreBar(UTDPkBattle b) {
    final fracA = scoreFraction(b.scoreA, b.scoreB);

    return TweenAnimationBuilder<double>(
      tween: Tween<double>(begin: fracA, end: fracA),
      duration: const Duration(milliseconds: 450),
      curve: Curves.easeOutCubic,
      builder: (context, value, _) {
        return SizedBox(
          height: 26,
          child: Stack(
            children: [
              Row(
                children: [
                  Expanded(
                    flex: (value * 1000).round().clamp(1, 999),
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          colors: [
                            widget.config.scoreColorA,
                            Color.lerp(
                                widget.config.scoreColorA, Colors.white, 0.25)!,
                          ],
                        ),
                      ),
                      child: Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 10),
                          child: _scoreText('${b.scoreA}'),
                        ),
                      ),
                    ),
                  ),
                  Expanded(
                    flex: ((1 - value) * 1000).round().clamp(1, 999),
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          colors: [
                            Color.lerp(
                                widget.config.scoreColorB, Colors.white, 0.25)!,
                            widget.config.scoreColorB,
                          ],
                        ),
                      ),
                      child: Align(
                        alignment: AlignmentDirectional.centerEnd,
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 10),
                          child: _scoreText('${b.scoreB}'),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
              // The spark riding the boundary. It is what makes the line read
              // as a fight being pushed one way rather than a progress bar.
              Positioned.fill(
                child: FractionallySizedBox(
                  alignment: Alignment.centerLeft,
                  widthFactor: value,
                  child: Align(
                    alignment: Alignment.centerRight,
                    child: _SeamSpark(
                      colorA: widget.config.scoreColorA,
                      colorB: widget.config.scoreColorB,
                    ),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _scoreText(String value) => Text(
        value,
        style: const TextStyle(
          color: Colors.white,
          fontSize: 14,
          fontWeight: FontWeight.w800,
          shadows: [Shadow(color: Color(0x66000000), blurRadius: 2)],
        ),
      );

  /// The time left, over the seam.
  Widget _timerPill(int remaining) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: const Color(0xB3000000),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.local_fire_department,
              size: 13, color: Color(0xFFFF6B6B)),
          const SizedBox(width: 4),
          Text(
            _fmtDuration(remaining),
            style: const TextStyle(
              color: Colors.white,
              fontSize: 12,
              fontWeight: FontWeight.bold,
              // Tabular figures: without them the pill twitches on every tick
              // as glyph widths change, and the eye catches that movement in
              // an otherwise still moment.
              fontFeatures: [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }

  /// Both sides' top contributors, each group under its own host and ranked
  /// INWARD — first place nearest the seam, where the two leaders face each
  /// other.
  Widget _giftersRow(UTDPkBattle b) {
    final n = widget.config.topGiftersCount;
    final a = b.topA.take(n).toList();
    final bb = b.topB.take(n).toList();
    return Container(
      height: 34,
      color: const Color(0x99000000),
      padding: const EdgeInsets.symmetric(horizontal: 6),
      child: Row(
        children: [
          Expanded(
            child: Row(
              // Reversed so rank 1 lands closest to the centre line.
              children: [
                for (var i = a.length - 1; i >= 0; i--)
                  _gifter(a[i], i + 1, widget.config.scoreColorA),
              ],
            ),
          ),
          Expanded(
            child: Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                for (var i = 0; i < bb.length; i++)
                  _gifter(bb[i], i + 1, widget.config.scoreColorB),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _gifter(UTDPkContributor c, int rank, Color accent) {
    final avatar = (c.avatar != null && c.avatar!.isNotEmpty)
        ? NetworkImage(c.avatar!)
        : null;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 3),
      child: SizedBox(
        width: 30,
        height: 30,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            CircleAvatar(
              radius: 13,
              backgroundColor: widget.theme.surface,
              backgroundImage: avatar,
              onBackgroundImageError: avatar == null ? null : (_, __) {},
              child: avatar == null
                  // Never a letter taken from an identity: a nameless sender
                  // gets a person icon, not the first digit of their user id.
                  ? (c.name == null || c.name!.trim().isEmpty
                      ? Icon(Icons.person,
                          size: 14, color: widget.theme.onSurface)
                      : Text(
                          c.name!.trim().characters.first.toUpperCase(),
                          style: TextStyle(
                            color: widget.theme.onSurface,
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                          ),
                        ))
                  : null,
            ),
            PositionedDirectional(
              bottom: -1,
              start: -1,
              child: Container(
                width: 13,
                height: 13,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: accent,
                  shape: BoxShape.circle,
                  border: Border.all(color: const Color(0xFF000000), width: 1),
                ),
                child: Text(
                  '$rank',
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 8,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  // --- Terminal result flash ---

  Widget _buildResult(UTDPkBattle b) {
    final local = widget.controller.localIdentity ?? '';
    final side = b.sideOf(local);
    final String label;
    if (b.winner == UTDPkWinner.draw) {
      label = widget.strings.pkResultDraw;
    } else if (side != null &&
        ((side == 'a' && b.winner == UTDPkWinner.a) ||
            (side == 'b' && b.winner == UTDPkWinner.b))) {
      label = widget.strings.pkResultWin;
    } else if (side != null) {
      label = widget.strings.pkResultLose;
    } else {
      // Audience: announce the winning host by name.
      label = b.winner == UTDPkWinner.a
          ? b.hostAName
          : b.winner == UTDPkWinner.b
              ? b.hostBName
              : widget.strings.pkResultDraw;
    }

    // NOT Positioned — same competing-ParentDataWidget hazard as _buildActive.
    return SizedBox.expand(
      child: IgnorePointer(
        child: Align(
          alignment: const Alignment(0, -0.35),
          child: Container(
            padding:
                const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
            decoration: BoxDecoration(
              color: const Color(0xCC000000),
              borderRadius: BorderRadius.circular(16),
            ),
            child: Text(
              label,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 20,
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
        ),
      ),
    );
  }

  // --- helpers ---

  ImageProvider? _avatarProvider(String identity, {String? url}) {
    final resolved = url ?? widget.controller.avatarUrlFor(identity);
    if (resolved == null || resolved.isEmpty) return null;
    return NetworkImage(resolved);
  }

  /// The first letter of the host's name — or a person icon when there is no
  /// name. Never a character taken from an identity: the model no longer falls
  /// back to one, and a "4" in this circle (the first digit of identity 48)
  /// was read as a score by the people watching.
  Widget _initialsOrIcon(String name) {
    final trimmed = name.trim();
    if (trimmed.isEmpty) {
      return Icon(Icons.person, color: widget.theme.onSurface, size: 28);
    }
    return Text(
      trimmed.characters.first.toUpperCase(),
      style: TextStyle(
        color: widget.theme.onSurface,
        fontSize: 22,
        fontWeight: FontWeight.bold,
      ),
    );
  }

  static String _fmtDuration(int seconds) {
    final m = (seconds ~/ 60).toString().padLeft(2, '0');
    final s = (seconds % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }
}

class _CountdownGlyph extends StatelessWidget {
  /// 3, 2, 1, or 0 for the GO beat.
  final int step;
  final String goLabel;

  const _CountdownGlyph({required this.step, required this.goLabel});

  @override
  Widget build(BuildContext context) {
    final isGo = step <= 0;
    final label = isGo ? goLabel : '$step';
    // SizedBox, not a Container with `alignment`. A Container that is given an
    // alignment expands to fill whatever bounded space it is handed — and
    // `Center` inside a `Positioned.fill` hands it the entire pane band. The
    // "3" was drawn as a gradient rectangle across the whole battle area, which
    // is exactly what the first live build showed.
    return SizedBox(
      width: isGo ? 108 : 72,
      height: 72,
      child: DecoratedBox(
        decoration: BoxDecoration(
          shape: isGo ? BoxShape.rectangle : BoxShape.circle,
          borderRadius: isGo ? BorderRadius.circular(36) : null,
          gradient: const LinearGradient(
            colors: [Color(0xFF4C6FFF), Color(0xFFFF4C6F)],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
          boxShadow: const [
            BoxShadow(color: Color(0x66000000), blurRadius: 10),
          ],
        ),
        child: Center(
          child: Text(
            label,
            style: TextStyle(
              color: Colors.white,
              fontSize: isGo ? 26 : 34,
              fontWeight: FontWeight.w900,
              letterSpacing: 0.5,
            ),
          ),
        ),
      ),
    );
  }
}

/// The glowing seam between the two sides of the score bar.
///
/// A plain colour boundary reads as a progress bar. This reads as a fight: it
/// sits on the line, it carries both sides' colours, and when the line moves it
/// moves with it — so a contribution that changes the score is something the room SEES,
/// not something it has to notice.
class _SeamSpark extends StatelessWidget {
  final Color colorA;
  final Color colorB;

  const _SeamSpark({required this.colorA, required this.colorB});

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 26,
      height: 26,
      child: Center(
        child: Container(
          width: 20,
          height: 20,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: LinearGradient(colors: [colorA, colorB]),
            boxShadow: [
              BoxShadow(
                color: Color.lerp(colorA, colorB, 0.5)!.withValues(alpha: 0.7),
                blurRadius: 8,
              ),
            ],
          ),
          child: const Icon(
            Icons.bolt,
            size: 13,
            color: Colors.white,
          ),
        ),
      ),
    );
  }
}
