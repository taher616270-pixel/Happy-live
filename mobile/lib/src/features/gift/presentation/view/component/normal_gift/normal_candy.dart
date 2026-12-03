import 'package:general/src/features/gift/presentation/gift_host.dart';
import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/domain/gift_combo.dart';
import 'package:general/src/features/gift/domain/gift_combo_session.dart';
import 'package:percent_indicator/percent_indicator.dart';

/// The circle of the combo. It is the face of one [GiftComboSession]: the press of Send is its first tap, every tap on the circle is one
/// more, and the batch leaves as one send when the panel's window passes without a tap (at once when the window is zero).
class NormalCandy extends StatefulWidget {
  /// A batch has begun: the sender's own gift is drawn now.
  final void Function(GiftComboBatch batch) onStart;

  /// The batch is complete: it goes to the server.
  final void Function(GiftComboBatch batch) onFlush;

  /// What one tap adds: the count the sender picked (1 / 9 / 99 / 999).
  final int Function() picked;

  /// Whether one more tap of [add] gifts on top of [open] already tapped may go (the balance is checked here, before anything is drawn or
  /// sent); false means the tap was refused and the sender was told why.
  final bool Function(int add, int open) accept;
  /// Whether finishing a combo may dismiss the gift sheet.
  ///
  /// A place keeps its own screen behind the sheet, so closing it returns the
  /// sender to the place. A feed place (a moment, a reel) is the screen behind
  /// the sheet, so closing would take the sender out of the content they were
  /// looking at.
  final bool closesSheetAfterCombo;
  final List<Color> gradientColors;
  const NormalCandy({
    required this.onStart,
    required this.onFlush,
    required this.picked,
    required this.accept,
    this.closesSheetAfterCombo = true,
    required this.gradientColors,
    super.key,
  });

  @override
  NormalCandyState createState() => NormalCandyState();
}

class NormalCandyState extends State<NormalCandy>
    with TickerProviderStateMixin {
  late final GiftComboSession _session;

  /// Taps in the open batch, what the circle counts.
  int get compo => _session.taps;

  /// Null exactly when [GiftCombo.normalSendDelay] is zero: there is no
  /// window to drain a ring over, and an `AnimationController` with a zero
  /// duration divides by zero internally - so it is never created.
  AnimationController? _progressController;
  late final AnimationController animationController;

  @override
  void initState() {
    super.initState();
    animationController = AnimationController(
      duration: const Duration(milliseconds: 2000),
      vsync: this,
    )..repeat();
    if (GiftCombo.normalSendDelay > Duration.zero) {
      _progressController = AnimationController(
        // The ring drains over exactly the window it represents.
        duration: GiftCombo.normalSendDelay,
        vsync: this,
      );
    }
    _session = GiftComboSession(
      delay: () => GiftCombo.normalSendDelay,
      onStart: widget.onStart,
      onFlush: _flushed,
    );
    GiftCombo.active.value = TypeCandy.normalCandy;
    // The press of Send that opened this circle is the first tap (the bar has already checked the balance for it).
    _building = true;
    _tapped();
    _building = false;
  }

  @override
  void dispose() {
    _closing = true;
    _session.dispose();
    GiftCombo.active.value = TypeCandy.non;
    _progressController?.dispose();
    animationController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        if (compo != 0)
          Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: '${GiftStrings.combo.tr()}  ',
                  style: context.bodyMedium.colorExt(AppRole.textPrimary),
                ),
                TextSpan(
                  text: compo.toString(),
                  style: context.bodyMedium.colorExt(
                      widget.gradientColors.isNotEmpty
                          ? widget.gradientColors.first
                          : AppRole.gold),
                ),
              ],
            ),
          ),
        SizedBox(width: AppSpace.xl.w),
        InkWell(
          onTap: () {
            if (!widget.accept(widget.picked(), _session.units)) return;
            setState(_tapped);
          },
          child: Stack(
            alignment: Alignment.center,
            children: [
              RotationTransition(
                turns: animationController,
                child: ClipOval(
                  child: PlaceWidget('wallet.coin_icon', args: {
                    'width': 50.w,
                    'height': 50.h,
                    'fit': BoxFit.fill,
                    'fallbackKind': 'coinsVip',
                  }),
                ),
              ),
              // No ring at all for a zero send delay: nothing is left to
              // drain over, and the gift already left on the tap.
              if (_progressController != null)
                AnimatedBuilder(
                  animation: _progressController!,
                  builder: (context, _) {
                    final percent = _progressController!.value;
                    return CircularPercentIndicator(
                      radius: 34.r,
                      lineWidth: 3,
                      animation: true,
                      curve: Curves.ease,
                      animateFromLastPercent: true,
                      addAutomaticKeepAlive: true,
                      percent: percent < 1 ? percent : 1,
                      backgroundColor: AppRole.textSecondary,
                      progressColor: widget.gradientColors.isNotEmpty
                          ? widget.gradientColors.first
                          : AppRole.gold,
                    );
                  },
                ),
            ],
          ),
        ),
      ],
    );
  }

  bool _closing = false;
  bool _building = false;

  void _tapped() {
    _progressController
      ?..stop()
      ..reset()
      ..forward();
    _session.tap(widget.picked());
  }

  /// The batch left (the window passed, the circle was tapped with no window, or the sheet is closing).
  void _flushed(GiftComboBatch batch) {
    widget.onFlush(batch);
    _progressController?.reset();
    if (_closing) return;
    // a window of zero sends inside initState: what follows (the notifier, the sheet) waits for the frame to finish
    if (_building) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _afterFlush());
      return;
    }
    _afterFlush();
  }

  void _afterFlush() {
    if (_closing) return;
    GiftCombo.active.value = TypeCandy.non;
    if (widget.closesSheetAfterCombo && mounted && Navigator.canPop(context) && !GiftHost.onHostScreen) {
      Navigator.pop(context);
    }
  }
}
