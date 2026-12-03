import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/features/gift/gift_sheet_colors.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/gift/domain/gift_affordability.dart';
import 'package:general/src/features/gift/domain/gift_lucky_port.dart';
import 'package:general/src/features/gift/domain/gift_combo.dart';
import 'package:general/src/features/gift/presentation/send/gift_batch_flow.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_failure_toast.dart';
import 'package:general/src/features/gift/domain/gift_combo_session.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';
import 'dart:ui' as ui;

import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_bloc.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class GiftBottomBar extends StatefulWidget {
  const GiftBottomBar({
    required this.showData,
    required this.transport,
    required this.sizeFactor,
    required this.containerBackgroundColor,
    required this.containerTopPadding,
    required this.coinImageScale,
    required this.rechargeTextColor,
    required this.showRechargeArrow,
    required this.rechargeArrowColor,
    required this.sendButtonBorderWidth,
    required this.sendButtonBorderColor,
    required this.numberDropdownIconColor,
    required this.sendButtonGradientColors,
    required this.sendButtonBorderRadius,
    required this.dialogBackgroundColor,
    required this.dialogBorderColor,
    required this.selectionColor,
    required this.numberFormatPrefix,
    this.micoLayout = false,
    super.key,
  });

  final bool showData;

  /// Where this sheet sends to. The only thing in the sheet that knows whether
  /// it is over a place, a place or a moment.
  final GiftTransport transport;
  final double sizeFactor;
  final Color containerBackgroundColor;
  final double containerTopPadding;
  final double coinImageScale;
  final Color rechargeTextColor;
  final bool showRechargeArrow;
  final Color rechargeArrowColor;
  final double sendButtonBorderWidth;
  final Color sendButtonBorderColor;
  final Color numberDropdownIconColor;
  final List<Color> sendButtonGradientColors;
  final double sendButtonBorderRadius;
  final Color dialogBackgroundColor;
  final Color dialogBorderColor;
  final Color selectionColor;
  final String numberFormatPrefix;

  /// The `mico` look of the bar: the balance, a capsule of the sizes and Send at its end. Sending, the combo and the balance checks are the same code.
  final bool micoLayout;

  static ValueNotifier<int> numberOfGift = ValueNotifier(1);

  /// The sizes a sender can pick: the list of the dialog and of the `mico` chips.
  static const List<int> quantities = [1, 5, 9, 99, 999, 9999];
  static TypeGift giftType = TypeGift.normal;
  /// The combo's on-screen state. It lives in GiftCombo now - the combo
  /// belongs to gifts, not to this place screen - and this stays as the one
  /// object so the eighteen readers still on this name see exactly what the
  /// combo widgets write. Two notifiers for one piece of state would have
  /// meant the sheet never noticing a combo had started.
  static ValueNotifier<TypeCandy> get typeCandy => GiftCombo.active;

  /// Whether the send button takes the LUCKY path for [transport].
  ///
  /// Two questions, and the first one used to be missing: does the DESTINATION
  /// offer lucky gifts, and is the chosen gift a lucky one. Reading the gift
  /// type alone meant a lucky gift that reached the sheet of a moment or a reel
  /// - neither of which seats anyone - was still sent down the place's lucky
  /// endpoint, carrying the moment or reel id in the place field. The two
  /// catalog filters were the only thing keeping one out of that sheet.
  ///
  /// The server refuses a lucky id on the moment and reel endpoints too
  /// (backend 7753a0b). This is the second belt over that one, not a
  /// replacement for it: a client is never a guard.
  static bool takesLuckyPath(GiftTransport transport) =>
      GiftLucky.offeredOn(transport) &&
      (GiftScreen.chosenGift?.type == 'lucky_gift' ||
          giftType == TypeGift.lucky);

  @override
  State<GiftBottomBar> createState() => _GiftBottomBarState();
}

class _GiftBottomBarState extends State<GiftBottomBar> {
  @override
  void initState() {
    super.initState();
    _loadUserCoins();
  }

  Future<void> _loadUserCoins() async {
    try {
      await Places.call('wallet.balance', {'op': 'refresh'});
    } catch (error) {
      Methods.printLog(
        'GiftBottomBar getUserCoins failed: ${NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error))}',
      );
    }
  }

  @override
  void dispose() {
    GiftUserOnly.userSelected = "";
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return GiftLucky.wrapSendErrors(
      BlocConsumer<GiftSendBloc, GiftSendState>(
        bloc: di<GiftSendBloc>(),
        builder: (context, state) {
          if (widget.micoLayout) return _micoBar(context);
          return Directionality(
            textDirection: ui.TextDirection.ltr,
            child: Builder(builder: (context) {
              return Container(
                decoration: BoxDecoration(
                  color: GiftBottomBar.typeCandy.value == TypeCandy.luckyCandy
                      ? ColorManager.transparent
                      : widget.containerBackgroundColor,
                  borderRadius: const BorderRadius.only(
                    topRight: Radius.circular(AppRadius.lg),
                    topLeft: Radius.circular(AppRadius.lg),
                  ),
                ),
                padding: EdgeInsets.only(
                  bottom: 5.h * widget.sizeFactor,
                  top: widget.containerTopPadding,
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.start,
                  children: [
                    if (widget.showData) ...[
                      const Spacer(flex: 1),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.start,
                        children: [
                          ClipRRect(
                            borderRadius:
                                BorderRadius.circular(AppRadius.xl.r * widget.sizeFactor),
                            child: _coinIcon(100 / widget.coinImageScale),
                          ),
                          AppSpace.xs.wBox,
                          Padding(
                            padding: EdgeInsets.symmetric(
                                horizontal: 2.0 * widget.sizeFactor),
                            child: ValueListenableBuilder<String?>(
                              valueListenable: PlaceValue.listenable<String>('wallet.balance', 'coins'),
                              builder: (context, myCoins, _) {
                                return ConstrainedBox(
                                  constraints: BoxConstraints(
                                    minWidth: 10.w * widget.sizeFactor,
                                    maxWidth: 100.w * widget.sizeFactor,
                                  ),
                                  child: FittedBox(
                                    child: Text(
                                      myCoins ?? '0',
                                      style: context.bodyMedium
                                          .colorExt(AppRole.onDark)
                                          .bold
                                          .copyWith(
                                              fontSize: AppText.body(context).fontSize! * widget.sizeFactor),
                                      maxLines: 1,
                                    ),
                                  ),
                                );
                              },
                            ),
                          ),
                        ],
                      ),
                      AppSpace.xs.wBox,
                      AppButton.styled(
                        onPressed: () =>
                            Places.call('wallet.open', {'context': context}),
                        title: Row(
                          children: [
                            TextWidget(
                              GiftStrings.recharge.tr(),
                              style: context.bodyLarge.w600
                                      .colorExt(widget.rechargeTextColor)
                                      .copyWith(
                                          fontSize: AppText.caption(context).fontSize! * widget.sizeFactor * 1.3),
                            ),
                            if (widget.showRechargeArrow) ...[
                              AppSpace.xs.wBox,
                              Icon(
                                Icons.arrow_forward_ios_rounded,
                                size: 13.h * widget.sizeFactor,
                                color: widget.rechargeArrowColor,
                              ),
                            ]
                          ],
                        ),
                        backgroundColor: ColorManager.transparent,
                        isFittedBox: false,
                        paddingButton: context.paddingZero(),
                        titleColor: AppRole.orange,
                        fontSize: AppText.caption(context).fontSize! * widget.sizeFactor,
                        width: 80.w * widget.sizeFactor,
                        height: 30.h * widget.sizeFactor,
                        radius: 8 * widget.sizeFactor,
                      ),
                    ],
                    Spacer(
                        flex: GiftBottomBar.typeCandy.value ==
                                TypeCandy.luckyCandy
                            ? 1
                            : 10),
                    // Candy / Gift Section
                    ValueListenableBuilder<TypeCandy>(
                      valueListenable: GiftBottomBar.typeCandy,
                      builder: (context, typeCandy, _) {
                        if (typeCandy == TypeCandy.normalCandy) {
                          return NormalCandy(
                            onStart: _startBatch,
                            onFlush: _sendBatch,
                            picked: () => GiftBottomBar.numberOfGift.value,
                            accept: _acceptTap,
                            closesSheetAfterCombo:
                                !widget.transport.hasFixedRecipient,
                            gradientColors: widget.sendButtonGradientColors,
                          );
                        } else if (typeCandy == TypeCandy.luckyCandy) {
                          return GiftLucky.port?.candy(
                                transport: widget.transport,
                                showData: widget.showData,
                                gradientColors: widget.sendButtonGradientColors,
                              ) ??
                              const SizedBox.shrink();
                        } else {
                          // Custom Gift Button
                          return Container(
                            width: 130.w * widget.sizeFactor,
                            height: 35.h * widget.sizeFactor,
                            decoration: BoxDecoration(
                              color: ColorManager.transparent,
                              borderRadius: AppRadius.xl.radius,
                              border: Border.all(
                                width: widget.sendButtonBorderWidth,
                                color: widget.sendButtonBorderColor,
                              ),
                            ),
                            child: Row(
                              children: [
                                Expanded(
                                  flex: 1,
                                  child: InkWell(
                                    onTap: () {
                                      showAppBottomSheet<void>(
                                        context,
                                        bare: true,
                                        child: sendDialog(context),
                                      );
                                    },
                                    child: Container(
                                      decoration: BoxDecoration(
                                        borderRadius: BorderRadius.only(
                                          topLeft: Radius.circular(
                                              12.r * widget.sizeFactor),
                                          bottomLeft: Radius.circular(
                                              12.r * widget.sizeFactor),
                                        ),
                                      ),
                                      child: Row(
                                        mainAxisAlignment:
                                            widget.sizeFactor < 1.0
                                                ? MainAxisAlignment.center
                                                : MainAxisAlignment.spaceEvenly,
                                        crossAxisAlignment:
                                            CrossAxisAlignment.center,
                                        children: [
                                          ValueListenableBuilder<int>(
                                            valueListenable:
                                                GiftBottomBar.numberOfGift,
                                            builder: (context, index, _) {
                                              return Text(
                                                GiftBottomBar.numberOfGift.value
                                                    .toString(),
                                                style: context.bodyMedium
                                                    .size(
                                                        16 * widget.sizeFactor)
                                                    .colorExt(ColorManager
                                                        .whiteColor),
                                              );
                                            },
                                          ),
                                          AppSpace.xs.wBox,
                                          Icon(
                                            Icons.keyboard_arrow_down,
                                            color:
                                                widget.numberDropdownIconColor,
                                            size: 18.sp * widget.sizeFactor,
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                ),
                                Expanded(
                                  flex: 1,
                                  child: BlocBuilder<GiftBloc, GiftState>(
                                    bloc: di<GiftBloc>(),
                                    buildWhen: (prev, curr) =>
                                        prev.isDownloadingGift !=
                                        curr.isDownloadingGift,
                                    builder: (context, giftState) {
                                      final isDownloading =
                                          giftState.isDownloadingGift;
                                      // Greyed like a download in flight while nobody is picked: a tap
                                      // still explains why (toast below), but the button no longer
                                      // looks ready to send.
                                      return ValueListenableBuilder<
                                          Map<int, SelectedObject>>(
                                        valueListenable: GiftUser.userSelected,
                                        builder: (context, selected, _) {
                                      final dim = giftSendLooksDisabled(
                                        isDownloading: isDownloading,
                                        recipientCount: selected.length,
                                      );
                                      return Container(
                                        decoration: BoxDecoration(
                                          gradient: widget
                                                  .sendButtonGradientColors
                                                  .isNotEmpty
                                              ? LinearGradient(
                                                  begin: Alignment.centerLeft,
                                                  end: Alignment.centerRight,
                                                  colors: dim
                                                      ? [
                                                          AppRole.textSecondary
                                                              .withValues(
                                                                  alpha: 0.75),
                                                          AppRole.textSecondary
                                                              .withValues(
                                                                  alpha: 0.95),
                                                          AppRole.textSecondary,
                                                          AppRole.textSecondary
                                                              .withValues(
                                                                  alpha: 0.85),
                                                        ]
                                                      : widget
                                                          .sendButtonGradientColors,
                                                  stops: dim
                                                      ? const [
                                                          0.0,
                                                          0.35,
                                                          0.6,
                                                          1.0
                                                        ]
                                                      : null,
                                                )
                                              : null,
                                          color: widget.sendButtonGradientColors
                                                  .isEmpty
                                              ? (dim
                                                  ? AppRole.textSecondary
                                                  : AppRole.gold)
                                              : null,
                                          borderRadius: BorderRadius.only(
                                            topRight: Radius.circular(
                                                widget.sendButtonBorderRadius),
                                            bottomRight: Radius.circular(
                                                widget.sendButtonBorderRadius),
                                          ),
                                        ),
                                        child: InkWell(
                                          borderRadius: BorderRadius.only(
                                            topRight: Radius.circular(
                                                widget.sendButtonBorderRadius),
                                            bottomRight: Radius.circular(
                                                widget.sendButtonBorderRadius),
                                          ),
                                          onTap: isDownloading
                                              ? null
                                              : () => _send(context),
                                          child: Center(
                                            child: Text(
                                              StringManager.send.tr(),
                                              textAlign: TextAlign.center,
                                              style: context.bodyMedium
                                                  // Dark place ink, not the
                                                  // theme accent's white: this
                                                  // button is painted with
                                                  // the gold role, and the "All"
                                                  // pill above it in the same
                                                  // sheet already uses this
                                                  // token on the same gold.
                                                  .colorExt(AppRole.coverBlack)
                                                  .copyWith(
                                                      fontSize: AppText.body(context).fontSize! * widget.sizeFactor),
                                            ),
                                          ),
                                        ),
                                      );
                                        },
                                      );
                                    },
                                  ),
                                ),
                              ],
                            ),
                          );
                        }
                      },
                    ),
                    const Spacer(flex: 1),
                  ],
                ),
              );
            }),
          );
        },
        listener: (_, state) {
          if (state is GiftSendSuccess) {
            GiftBottomBar.numberOfGift.value = 1;
            // The level/experience refresh used to ALSO fire here, so every
            // gift sent two identical GetMyLevelData network calls. It now
            // lives only in GiftSendBloc's success branch: the bloc is a
            // lazy singleton scoped to the place, so it still refreshes when
            // the user dismisses the gift sheet while the send is in flight —
            // this listener would already be disposed and would skip it.
            // The place refreshes from its bloc the same way.
          } else if (state is GiftSendFailure) {
            showGiftSendFailure(context, state);
            GiftBottomBar.numberOfGift.value = 1;
          }
        },
      ),
    );
  }

  /// The coin of the wallet, in the size of the look that draws it.
  Widget _coinIcon(double size) => PlaceWidget('wallet.coin_icon', args: {'size': size, 'fallbackAsset': GiftAssets.coinPayment});

  /// The tap of Send: every guard (connection, recipient, gift, balance) before the combo opens. One path for every look of the bar.
  void _send(BuildContext context) {
    if (!ConnectivityService()
        .isConnected) {
      AppDialog.open(
        context: context,
        builder: (_) =>
            AppDialog.animated(
              titleColor: AppRole.textPrimary,
              descriptionColor: AppRole.textSecondary,
          title: StringManager
              .noConnection
              .tr(),
          description: GiftStrings.internetConnection
              .tr(),
          needPopScope: false,
          isHideConfirm: true,
          cancelText:
              StringManager.cancel
                  .tr(),
          isUpdateDialog: true,
          onTapCancel: () =>
              Navigator.pop(
                  context),
        ),
      );
      return;
    }
    if (GiftUser.userSelected
        .value.isEmpty) {
      AppToast.error(context, GiftStrings.noUsersSelected
            .tr());
      return;
    }
    if (GiftScreen.chosenGift ==
        null) {
      AppToast.error(context, GiftStrings.noGiftSelected
            .tr());
      return;
    }
    if (GiftBottomBar
        .takesLuckyPath(
            widget.transport)) {
      // Affordability of one full
      // round (P × m × N) BEFORE
      // the first send — the old
      // order fired the request
      // first, then checked.
      //
      // Priced through the one
      // guard, so an empty
      // selection is refused here
      // too. It used to be priced
      // as a single recipient
      // instead — the same
      // "empty means fine" shape
      // the normal path had.
      final refusal =
          refuseGiftSend(
        unitPrice: GiftScreen
                .chosenGift
                ?.price ??
            0,
        totalUnits: GiftBottomBar
            .numberOfGift.value,
        recipientCount: GiftUser
            .userSelected
            .value
            .length,
        myCoins: int.tryParse(PlaceValue.listenable<String>('wallet.balance', 'coins').value ?? '') ??
            0,
        // A lucky gift is bought,
        // never spent from the
        // bag.
        isBag: false,
      );
      if (refusal ==
          GiftSendRefusal
              .insufficientCoins) {
        Places.call('wallet.spend_shortfall', {'context': context, 'price': (GiftScreen
                      .chosenGift
                      ?.price ??
                  0) *
              GiftBottomBar
                  .numberOfGift
                  .value *
              GiftUser
                  .userSelected
                  .value
                  .length, 'balance': int.tryParse(PlaceValue.listenable<String>('wallet.balance', 'coins').value ?? '') ??
              0, 'fixedPalette': true});
        return;
      }
      if (refusal != null) {
        AppToast.error(context, GiftStrings.noUsersSelected
              .tr());
        return;
      }
      GiftLucky.port
          ?.startCombo(
              widget.transport);
      GiftBottomBar
              .typeCandy.value =
          TypeCandy.luckyCandy;
    } else {
      // the balance is checked BEFORE the combo opens, so nothing is drawn or sent
      // for a send the sender cannot pay
      if (!_acceptTap(GiftBottomBar.numberOfGift.value, 0)) return;
      GiftBottomBar
              .typeCandy.value =
          TypeCandy.normalCandy;
    }
  }

  Widget sendDialog(BuildContext context) {
    const numbers = GiftBottomBar.quantities;

    String formatNumber(int number) {
      return widget.numberFormatPrefix.isEmpty
          ? '$number'
          : '$number${widget.numberFormatPrefix}';
    }

    return Directionality(
      textDirection: ui.TextDirection.ltr,
      child: Container(
        height: MediaQuery.of(context).size.height * 0.235,
        margin: context.paddingOnly(
          bottom: AppSpace.section,
          start: 150,
        ),
        width: 100.w,
        decoration: BoxDecoration(
          borderRadius: AppRadius.sm.radius,
          color: widget.dialogBackgroundColor,
          border: Border.all(
            color: widget.dialogBorderColor,
          ),
        ),
        child: Column(
          children: numbers.map((giftNum) {
            return InkWell(
              onTap: () {
                GiftBottomBar.numberOfGift.value = giftNum;
                Navigator.pop(context);
              },
              child: Container(
                padding: context.paddingAll(AppSpace.xs),
                child: Center(
                  child: ValueListenableBuilder<int>(
                    valueListenable: GiftBottomBar.numberOfGift,
                    builder: (context, value, _) {
                      return Text(
                        formatNumber(giftNum),
                        style: TextStyle(
                          color: value == giftNum
                              ? widget.selectionColor
                              : AppRole.onDark,
                        ),
                      );
                    },
                  ),
                ),
              ),
            );
          }).toList(),
        ),
      ),
    );
  }

  int _balance() => int.tryParse(PlaceValue.listenable<String>('wallet.balance', 'coins').value ?? '') ?? 0;

  /// Whether a tap of [add] gifts on top of the [open] already tapped may go (see [GiftBatchFlow.refuseTap]); a refusal tells the sender why.
  bool _acceptTap(int add, int open) {
    final gift = GiftScreen.chosenGift;
    final myCoins = _balance();
    final recipients = GiftUser.userSelected.value.values.length;
    final refusal = GiftBatchFlow.refuseTap(
      unitPrice: gift?.price ?? 0,
      add: add,
      open: open,
      recipientCount: recipients,
      myCoins: myCoins,
      isBag: GiftBottomBar.giftType == TypeGift.bag,
    );
    if (refusal == null) return true;
    _tell(refusal, price: (gift?.price ?? 0) * (open + add) * recipients, balance: myCoins);
    return false;
  }

  void _tell(GiftSendRefusal refusal, {required int price, required int balance}) {
    if (!mounted) return;
    switch (refusal) {
      case GiftSendRefusal.noRecipient:
        AppToast.error(context, GiftStrings.noUsersSelected.tr());
      case GiftSendRefusal.insufficientCoins:
        // The same shortfall view every other spend shows, priced exactly as the backend would price this send.
        Places.call('wallet.spend_shortfall', {'context': context, 'price': price, 'balance': balance, 'fixedPalette': true});
    }
  }

  /// The first tap of a batch: the sender sees its own gift now, with nothing waited for. Everyone else sees it from the server's frame.
  void _startBatch(GiftComboBatch batch) => GiftBatchFlow.start(gift: GiftScreen.chosenGift, batch: batch);

  /// The batch is complete: ONE send of [GiftComboBatch.units] gifts under the batch's own key ([GiftBatchFlow.flush]).
  void _sendBatch(GiftComboBatch batch) {
    final gift = GiftScreen.chosenGift;
    final myCoins = _balance();
    final selected = GiftUser.userSelected.value.values;
    final refusal = GiftBatchFlow.flush(
      batch: batch,
      gift: gift,
      giftId: di<GiftBloc>().state.giftId.toString(),
      recipientIds: selected.map((u) => u.userId).toList(),
      recipientNames: selected.map((u) => u.name).toList(),
      giftType: GiftBottomBar.giftType.value,
      myCoins: myCoins,
      transport: widget.transport,
      bloc: di<GiftSendBloc>(),
    );
    if (refusal != null) _tell(refusal, price: (gift?.price ?? 0) * batch.units * selected.length, balance: myCoins);
  }
}

const double _micoBarHeight = 34;
const double _micoTouch = 44;
const double _micoSendWidth = 56;
const double _micoQtyCircle = 26;
const double _micoCoin = 16;

extension on _GiftBottomBarState {
  Widget _micoBar(BuildContext context) {
    return ValueListenableBuilder<TypeCandy>(
      valueListenable: GiftBottomBar.typeCandy,
      builder: (context, typeCandy, _) {
        final Widget middle;
        if (typeCandy == TypeCandy.normalCandy) {
          middle = NormalCandy(
            onStart: _startBatch,
            onFlush: _sendBatch,
            picked: () => GiftBottomBar.numberOfGift.value,
            accept: _acceptTap,
            closesSheetAfterCombo: !widget.transport.hasFixedRecipient,
            gradientColors: GiftSheetPaletteScope.of(context).send,
          );
        } else if (typeCandy == TypeCandy.luckyCandy) {
          middle = GiftLucky.port?.candy(transport: widget.transport, showData: widget.showData, gradientColors: GiftSheetPaletteScope.of(context).send) ?? const SizedBox.shrink();
        } else {
          middle = Expanded(child: _micoCapsule(context));
        }
        return Padding(
          padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
          child: Row(
            children: [
              if (widget.showData) _micoBalance(context),
              if (typeCandy == TypeCandy.non) AppSpace.sm.wBox else const Spacer(),
              middle,
              if (typeCandy != TypeCandy.non) const Spacer(),
            ],
          ),
        );
      },
    );
  }

  /// The balance and the way to the wallet: the coin, the number, an arrow (the whole of it opens the wallet).
  Widget _micoBalance(BuildContext context) {
    return InkWell(
      key: const ValueKey('gift_mico_balance'),
      onTap: () => Places.call('wallet.open', {'context': context}),
      child: SizedBox(
        height: _micoTouch,
        child: Row(
          children: [
            _coinIcon(_micoCoin),
            AppSpace.xs.wBox,
            ValueListenableBuilder<String?>(
              valueListenable: PlaceValue.listenable<String>('wallet.balance', 'coins'),
              builder: (context, coins, _) => ConstrainedBox(
                constraints: BoxConstraints(maxWidth: 90.w),
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(coins ?? '0', style: context.bodyMedium.size(16).bold.colorExt(GiftSheetPaletteScope.of(context).ink), maxLines: 1),
                ),
              ),
            ),
            Icon(Icons.chevron_right, size: _micoCoin.w, color: GiftSheetPaletteScope.of(context).ink),
          ],
        ),
      ),
    );
  }

  /// The capsule: the sizes, "other" (the classic list of sizes, over this bar) and Send at its end. It is 34 tall to the eye and 44 to the finger.
  Widget _micoCapsule(BuildContext context) {
    return SizedBox(
      height: _micoTouch,
      child: Stack(
        alignment: Alignment.center,
        children: [
          Container(
            height: _micoBarHeight,
            decoration: BoxDecoration(color: GiftSheetPaletteScope.of(context).capsule, borderRadius: AppRadius.full.radius),
          ),
          Row(
            children: [
              Expanded(
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: ValueListenableBuilder<int>(
                    valueListenable: GiftBottomBar.numberOfGift,
                    builder: (context, picked, _) => Row(
                      children: [
                        for (final n in GiftBottomBar.quantities) _micoQty(context, n, picked == n),
                        _micoOther(context),
                      ],
                    ),
                  ),
                ),
              ),
              _micoSend(context),
            ],
          ),
        ],
      ),
    );
  }

  Widget _micoQty(BuildContext context, int n, bool chosen) {
    return GestureDetector(
      key: ValueKey('gift_mico_qty_$n'),
      behavior: HitTestBehavior.opaque,
      onTap: () => GiftBottomBar.numberOfGift.value = n,
      child: Container(
        constraints: BoxConstraints(minWidth: _micoQtyCircle.w + AppSpace.sm.w, minHeight: _micoTouch),
        padding: context.paddingSymmetric(horizontal: AppSpace.sm),
        alignment: Alignment.center,
        child: Container(
          constraints: BoxConstraints(minWidth: _micoQtyCircle.w, minHeight: _micoQtyCircle.w),
          padding: context.paddingSymmetric(horizontal: AppSpace.xs),
          alignment: Alignment.center,
          decoration: chosen ? BoxDecoration(color: GiftSheetPaletteScope.of(context).ink, shape: BoxShape.circle) : null,
          child: Text('$n', style: context.bodyMedium.size(15).bold.colorExt(chosen ? GiftSheetPaletteScope.of(context).pink : GiftSheetPaletteScope.of(context).presetInk)),
        ),
      ),
    );
  }

  Widget _micoOther(BuildContext context) {
    return GestureDetector(
      key: const ValueKey('gift_mico_qty_other'),
      behavior: HitTestBehavior.opaque,
      onTap: () => showAppBottomSheet<void>(context, bare: true, child: sendDialog(context)),
      child: Container(
        constraints: const BoxConstraints(minHeight: _micoTouch),
        padding: context.paddingSymmetric(horizontal: AppSpace.sm),
        alignment: Alignment.center,
        child: Text(StringManager.other.tr(), style: context.bodyMedium.size(15).colorExt(GiftSheetPaletteScope.of(context).presetInk)),
      ),
    );
  }

  Widget _micoSend(BuildContext context) {
    return BlocBuilder<GiftBloc, GiftState>(
      bloc: di<GiftBloc>(),
      buildWhen: (prev, curr) => prev.isDownloadingGift != curr.isDownloadingGift,
      builder: (context, giftState) {
        final downloading = giftState.isDownloadingGift;
        return ValueListenableBuilder<Map<int, SelectedObject>>(
          valueListenable: GiftUser.userSelected,
          builder: (context, selected, _) {
            final dim = giftSendLooksDisabled(isDownloading: downloading, recipientCount: selected.length);
            return GestureDetector(
              key: const ValueKey('gift_mico_send'),
              behavior: HitTestBehavior.opaque,
              onTap: downloading ? null : () => _send(context),
              child: SizedBox(
                height: _micoTouch,
                child: Center(
                  child: Container(
                    width: _micoSendWidth.w,
                    height: _micoBarHeight,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      gradient: dim ? null : LinearGradient(colors: GiftSheetPaletteScope.of(context).send),
                      color: dim ? AppRole.textSecondary : null,
                      borderRadius: AppRadius.full.radius,
                    ),
                    // 19 bold: white on the pink is 3.06 to 3.61:1, which holds only as large text (SPEC 5.2)
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text(StringManager.send.tr(), style: context.bodyMedium.size(19).bold.colorExt(GiftSheetPaletteScope.of(context).sendInk)),
                    ),
                  ),
                ),
              ),
            );
          },
        );
      },
    );
  }
}
