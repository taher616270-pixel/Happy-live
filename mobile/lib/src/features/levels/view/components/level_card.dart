part of 'package:general/src/features/levels/view/level_page.dart';

/// The card at the top of a level page: the user, the level he holds on one ladder, the bar to the next level and the two experience figures.
/// The card is the app's accent (`AppRole.accent`, the colour the panel gives the app) and every ink on it is the ink the buttons of the app wear
/// on that colour ([LevelCard.inkFor]). The bar fills with that ink and its track is the same ink, see-through, so 0% looks empty on any colour.
/// Nothing in it has a fixed height: the card and the panel of the figures have a least height and grow with their text (a long title, a big
/// system font). The faint coin or diamond is drawn inside the card, under every text, and as a shade of the card, not in its own colours
/// ([markAlpha]): a picture of any colour can then only make the ink read better under it, never worse.
class LevelCard extends StatelessWidget {
  /// Which ladder the card reads: `sender` (wealth), `reciever` (charm), `charge`.
  final String type;

  /// The text of the title, with `{level}` where the level goes ("Wealth level {level}").
  final String titleKey;

  /// The alpha of the see-through ink: the track of the bar and the edge of the card.
  static const double trackAlpha = 0.3;

  /// How far the panel of the two figures moves away from the ink: a tenth of the way to black under a light ink, to white under a dark one.
  static const double panelShade = 0.1;

  /// How much of the faint coin or diamond shows over the card: a tenth, of the shade [awayFrom] picks.
  static const double markAlpha = 0.1;

  /// The ink on a card of the colour [card]: [onAccent] (what the buttons of the app wear on the accent) while it reads on the card (4.5:1),
  /// otherwise the black or white that does. The two always agree on the buttons and the card when the panel's `on_primary` is readable.
  static Color inkFor(Color card, Color onAccent) => ColorManager.readableInk(onAccent, [card]);

  /// The black or white that moves [card] away from [ink]: black under a light ink, white under a dark one. Whatever is laid over the card in it
  /// (the panel of the figures, the faint picture) keeps the ink at the contrast the card has or better, so an ink that reads on the card
  /// (4.5:1) reads on all of it, on any colour the buyer picked.
  static Color awayFrom(Color card, Color ink) => ink.computeLuminance() > card.computeLuminance() ? ColorMath.black : ColorMath.white;

  /// The panel behind the two figures: the card moved [panelShade] away from [ink], darker under a light ink and lighter under a dark one.
  /// It never reads worse than the card does, so an ink that reads on a card (4.5:1) reads on its panel too, whatever colour the buyer picked.
  /// (A panel of the ink itself, see-through over the card, pulls the panel toward the ink and took a red card's figures down to 4.3:1.)
  static Color panelFor(Color card, Color ink) => Color.alphaBlend(awayFrom(card, ink).withValues(alpha: panelShade), card);

  const LevelCard({
    super.key,
    required this.type,
    required this.titleKey,
  });

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<LevelBloc, AllLevelsState>(
      bloc: di<LevelBloc>(),
      buildWhen: (prev, curr) =>
          prev.userLevelsRequest != curr.userLevelsRequest ||
          prev.userLevels != curr.userLevels,
      builder: (context, state) {
        final card = AppRole.accent;
        final ink = inkFor(card, AppRole.onAccent);
        return AppAsyncView(
          reqState: state.userLevelsRequest,
          title: LevelsStrings.noLevels.tr(),
          subTitle: LevelsStrings.noLevelsMsg.tr(),
          onTap: () {
            di<LevelBloc>().add(GetUserLevels());
          },
          child: Padding(
            padding: context.paddingAll(25),
            child: Container(
              key: const ValueKey('level_card'),
              clipBehavior: Clip.antiAlias,
              width: double.infinity,
              constraints: BoxConstraints(minHeight: 180.h),
              decoration: BoxDecoration(
                borderRadius: 10.radius,
                border: Border.all(color: ink.withValues(alpha: trackAlpha), width: 1),
                color: card,
              ),
              child: Stack(
                children: [
                  // first, so it is under the texts; at the end of the card, the side the avatar is not on
                  if (_watermark(card, ink) case final mark?)
                    PositionedDirectional(
                      top: 0,
                      end: 5,
                      child: mark,
                    ),
                  Padding(
                    padding: context.paddingAll(8),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            UserImage(
                              image: MyDataModel.getInstance().profile?.image ?? '',
                              displayName: MyDataModel.getInstance().name ?? '',
                              borderRadius: 170.radius,
                              imageSize: 55.w,
                              border: Border.all(color: ink, width: 2),
                            ),
                            5.wBox,
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  TextWidget(
                                    titleKey.tr(namedArgs: {'level': _getCurrentLevel(type, state)}),
                                    isTranslate: false,
                                    style: context.bodyMedium.bold.size(18).colorExt(ink),
                                  ),
                                  7.hBox,
                                  SizedBox(
                                    width: 250.w,
                                    child: AppProgress.linear(
                                      key: const ValueKey('level_card_bar'),
                                      value: _getPercent(type, state),
                                      height: 6,
                                      color: ink,
                                      backgroundColor: ink.withValues(alpha: trackAlpha),
                                    ),
                                  ),
                                  SizedBox(
                                    width: 250.w,
                                    child: Row(
                                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                      children: [
                                        Flexible(
                                          child: TextWidget(
                                            LevelsStrings.levelLabel.tr(namedArgs: {'level': _getCurrentLevel(type, state)}),
                                            isTranslate: false,
                                            style: context.bodyMedium.size(15).colorExt(ink),
                                          ),
                                        ),
                                        Flexible(
                                          child: TextWidget(
                                            LevelsStrings.levelLabel.tr(namedArgs: {'level': _getNextLevel(type, state)}),
                                            isTranslate: false,
                                            style: context.bodyMedium.size(15).colorExt(ink),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        10.hBox,
                        Container(
                          key: const ValueKey('level_card_panel'),
                          constraints: BoxConstraints(minHeight: 80.h),
                          alignment: Alignment.center,
                          padding: context.paddingAll(10),
                          decoration: BoxDecoration(
                            color: panelFor(card, ink),
                            borderRadius: 12.radius,
                          ),
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Flexible(child: _figure(context, ink, _getCurrentExp(type, state), LevelsStrings.currentExperienceLevel)),
                              Container(
                                height: 40.h,
                                width: 1.w,
                                decoration: BoxDecoration(
                                  color: ink.withValues(alpha: 0.6),
                                  borderRadius: 5.radius,
                                ),
                              ),
                              Flexible(child: _figure(context, ink, _getRemaining(type, state), LevelsStrings.nextlevel)),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  /// A number over its caption, in the ink of the card. The caption wraps when it is long; the figure is as tall as its two lines.
  Widget _figure(BuildContext context, Color ink, String value, String captionKey) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        TextWidget(value, textAlign: TextAlign.center, style: context.bodyMedium.bold.size(15).colorExt(ink)),
        8.hBox,
        TextWidget(captionKey.tr(), textAlign: TextAlign.center, style: context.bodySmall.size(12).colorExt(ink)),
      ],
    );
  }

  /// The faint picture behind the card: coins for what the user spends (wealth, charge), diamonds for what he receives (charm).
  /// It is the shape of the picture in the shade of the card ([awayFrom] at [markAlpha]), not the picture in its own colours: a gold coin laid
  /// over a red card lightened the card behind the label under it toward the white ink, and the ink read 4.43:1 there where the card alone gives
  /// 4.83:1. A picture another feature puts in the place can be any colour, so the card does not trust its colours.
  Widget? _watermark(Color card, Color ink) {
    final picture = switch (type) {
      'sender' || 'charge' => PlaceWidget('wallet.coin_icon', args: {'width': 130.w, 'fit': BoxFit.fill, 'fallbackKind': 'coinsVip'}),
      'reciever' => PlaceWidget('wallet.coin_icon', args: {'kind': 'diamondsIcon', 'width': 130.w, 'fit': BoxFit.fill}),
      _ => null,
    };
    if (picture == null) return null;
    return ColorFiltered(
      colorFilter: ColorFilter.mode(awayFrom(card, ink).withValues(alpha: markAlpha), BlendMode.srcIn),
      child: picture,
    );
  }

  String _getCurrentLevel(String type, AllLevelsState state) {
    switch (type) {
      case 'sender':
        return state.userLevels?.level?.senderLevel.toString() ?? '';
      case 'reciever':
        return state.userLevels?.level?.reciverLevel.toString() ?? '';
      case 'charge':
        return state.userLevels?.chargeLevel?.currentLevel.toString() ?? '';
      default:
        return '';
    }
  }

  String _getNextLevel(String type, AllLevelsState state) {
    switch (type) {
      case 'sender':
        return state.userLevels?.level?.nextSenderLevel.toString() ?? '';
      case 'reciever':
        return state.userLevels?.level?.nextReciverLevel.toString() ?? '';
      case 'charge':
        return state.userLevels?.chargeLevel?.nextLevel.toString() ?? '';
      default:
        return '';
    }
  }

  /// The bar, 0 to 1. The wealth and charm answers send a percent (0 to 100); the charge answer sends the fraction itself.
  double _getPercent(String type, AllLevelsState state) {
    switch (type) {
      case 'sender':
        return (state.userLevels?.level?.senderPer?.toDouble() ?? 0.0) / 100;
      case 'reciever':
        return (state.userLevels?.level?.reciverPer?.toDouble() ?? 0.0) / 100;
      case 'charge':
        return (state.userLevels?.chargeLevel?.progress?.toDouble() ?? 0.0);
      default:
        return 0.0;
    }
  }

  String _getCurrentExp(String type, AllLevelsState state) {
    switch (type) {
      case 'sender':
        return state.userLevels?.level?.senderNum.toString() ?? '';
      case 'reciever':
        return state.userLevels?.level?.reciverNum.toString() ?? '';
      case 'charge':
        return state.userLevels?.chargeLevel?.currentExp.toString() ?? '';
      default:
        return '';
    }
  }

  String _getRemaining(String type, AllLevelsState state) {
    switch (type) {
      case 'sender':
        return formatExp(state.userLevels?.level?.remSenderLevel);
      case 'reciever':
        return formatExp(state.userLevels?.level?.remReceiverLevel);
      case 'charge':
        return formatExp(state.userLevels?.chargeLevel?.remaining);
      default:
        return '';
    }
  }
}
