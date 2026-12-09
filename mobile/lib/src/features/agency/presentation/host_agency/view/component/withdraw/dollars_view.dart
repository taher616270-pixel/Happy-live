import 'package:general/src/features/agency/agency_withdrawal_door.dart';
import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/core/base/place_view.dart';
import 'dart:async';

import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/search_manager/search_user_agency_bloc.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/user_search/presentation/search_screen/components/search_user_row.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/charge_rates_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_event.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_state.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/wallet_shared_widgets.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/wallet_log_screen.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/agency_parameters.dart';
import 'package:general/src/features/agency/agency_assets.dart';

/// The host's dollars card when the server says this user holds a host's dollars: `GET withdrawal/kinds` lists `host` (a member hosting in an
/// agency now, whatever else he is: the owner of the agency, a charge agency's owner, a BD). Roles are not guessed from `user_types`. Nothing
/// is drawn while it is asked, for anyone else, or without the withdrawal add-on.
class HostDollars extends StatefulWidget {
  const HostDollars({super.key});

  @override
  State<HostDollars> createState() => _HostDollarsState();
}

class _HostDollarsState extends State<HostDollars> {
  late final Future<bool> _isHost = AgencyWithdrawalDoor.offers(AgencyWithdrawalDoor.hostKind);

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<bool>(
      future: _isHost,
      builder: (context, held) {
        if (held.data != true) return const SizedBox.shrink();
        return Column(
          mainAxisSize: MainAxisSize.min,
          children: [const DollarsView(), SizedBox(height: AppSpace.md.h)],
        );
      },
    );
  }
}

/// The host's dollars, in his agency page (owner, 2026-11-14: the dollars are the agencies feature's, not the wallet's): the balance with the
/// way to the whole record, Send (to himself as coins, to a user, to a charge agency) and Withdraw (the withdrawal add-on's door, when it is
/// installed). [HostDollars] draws it for a host only; a host who left his agency has no host kind, so no dollars, until he joins another.
class DollarsView extends StatefulWidget {
  const DollarsView({super.key});

  static const ValueKey<String> amountKey = ValueKey('host_dollars_amount');
  static const ValueKey<String> recordKey = ValueKey('host_dollars_record');

  @override
  State<DollarsView> createState() => _DollarsViewState();
}

class _DollarsViewState extends State<DollarsView> {
  @override
  void initState() {
    super.initState();
    if (PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot').value?['loaded'] != true) {
      Places.call('wallet.balance', {'op': 'refresh'});
    }
  }

  void _openWithdraw() => AgencyWithdrawalDoor.go(context, kind: AgencyWithdrawalDoor.hostKind);

  void _openRecord() => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const WalletLogScreen()));

  /// Owner-requested send flow: a bottom sheet with the three protected
  /// transfer targets — self, user, shipping agency. All three go through
  /// [ChargeToBloc] -> `agencies/charge_to` (the tabbed path that honors
  /// freeze / window / minimum guards); never `/wallets/transfer`. Rates are
  /// fetched here so [enabled.self] is known before the sheet renders and the
  /// live coin preview has a starting value.
  void _showSendOptions() {
    di<ChargeRatesBloc>().add(const GetChargeRatesEvent());
    showWalletSheet(
      context: context,
      builder: (sheetContext) => SendOptionsSheet(
        onSendToMyself: () {
          Navigator.pop(sheetContext);
          _openSelfTransferDialog();
        },
        onSendToUser: () {
          Navigator.pop(sheetContext);
          _openTransferSheet(1);
        },
        onSendToShippingAgent: () {
          Navigator.pop(sheetContext);
          _openTransferSheet(0);
        },
      ),
    );
  }

  void _openTransferSheet(int type) {
    showWalletSheet(
      context: context,
      builder: (_) => SendTransferSheet(
        type: type,
        sendCharge: (sheetContext, {required targetId, required type, required usd}) {
          if (!di<ChargeToBloc>().state.requestState.isLoading) {
            di<ChargeToBloc>().add(
              SendCharge(
                context: sheetContext,
                uId: targetId,
                type: type,
                usd: usd,
              ),
            );
          }
        },
      ),
    );
  }

  void _openSelfTransferDialog() {
    showSelfTransferDialog(context, send: (userId, usd) {
      if (!di<ChargeToBloc>().state.requestState.isLoading) {
        di<ChargeToBloc>().add(SendCharge(context: context, uId: userId, type: 'user', usd: usd));
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<ChargeToBloc, ChargeToState>(
      bloc: di<ChargeToBloc>(),
      listener: (context, state) {
        if (state.requestState.isLoading) {
          AppToast.show(context, '', tone: AppToastTone.success, loading: true);
        } else if (state.requestState.isLoaded) {
          AppToast.success(context, AgencyStrings.transferSuccess.tr());
          Places.call('wallet.balance', {'op': 'refresh'});
          // back to this page from the send sheets and dialogs over it
          final page = ModalRoute.of(context);
          Navigator.of(context).popUntil((route) => route == page || route.isFirst);
        }
      },
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
        child: AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                children: [
                  ImageWidget(image: AgencyAssets.dollar1, height: AppSpace.xxxl.h, width: AppSpace.xxxl.h),
                  SizedBox(width: AppSpace.md.w),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        TextWidget(AgencyStrings.dollarsBalance.tr(), style: AppText.caption(context)),
                        SizedBox(height: AppSpace.xs.h),
                        ValueListenableBuilder<Map<String, Object?>?>(
                          valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                          builder: (context, _, __) {
                            final usd = _walletUsd();
                            return TextWidget(
                              usd == null ? '—' : walletUsdText(usd),
                              key: DollarsView.amountKey,
                              isTranslate: false,
                              maxLines: 1,
                              style: AppText.heading(context),
                            );
                          },
                        ),
                      ],
                    ),
                  ),
                  AppPillAction(key: DollarsView.recordKey, label: AgencyStrings.record.tr(), done: true, onTap: _openRecord),
                ],
              ),
              SizedBox(height: AppSpace.lg.h),
              Row(
                children: [
                  Expanded(
                    child: WalletActionButton(
                      icon: AgencyAssets.sendIcon,
                      label: StringManager.send.tr(),
                      filled: true,
                      onTap: _showSendOptions,
                    ),
                  ),
                  if (AgencyWithdrawalDoor.open) ...[
                    SizedBox(width: AppSpace.md.w),
                    Expanded(
                      child: WalletActionButton(
                        icon: AgencyAssets.agencyWallet,
                        label: AgencyStrings.withdraw.tr(),
                        filled: false,
                        onTap: _openWithdraw,
                      ),
                    ),
                  ],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

String _ltr(String text) => '${AppBidi.lri}$text${AppBidi.pdi}';

/// A wallet's dollars as both wallets write them (Khaled 11-21): the sign before the figure, no space, "$1,240.50", left to right in Arabic too.
String walletUsdText(num usd) => _ltr('\$${AppNum.adaptive(usd, maxFractionDigits: 2, floor: true)}');



/// "Send to myself", shared by the host's dollars and the agency wallet (owner 11-21: each wallet sends to its owner too): no search step, the
/// signed-in user is the target, straight to the amount / preview / confirm dialog the user and agency flows use ([showTransferDialog]), priced
/// and floored as `self`. [send] gets his id and the amount and fires the wallet's own call; the server sees `from == to` and prices it SELF.
/// [balanceOverride] is the agency wallet's own balance (see [showTransferDialog]).
void showSelfTransferDialog(
  BuildContext context, {
  required void Function(String userId, String usd) send,
  double? balanceOverride,
}) {
  final myData = di<FetchUserDataBloc>().state.userEntity;
  final TextEditingController amountController = TextEditingController();
  showTransferDialog(
    context,
    AgencySmallParam(
      id: myData?.uidText ?? '',
      name: myData?.name ?? '',
      image: myData?.profile?.image ?? '',
      idImage: IdViews.of(myData?.extras ?? UserExtras.none).image,
      specialId: IdViews.of(myData?.extras ?? UserExtras.none).numberText,
      imageColorEntity: myData?.imageColorEntity,
    ),
    null,
    'self',
    () => send(myData?.id?.toString() ?? '', amountController.text),
    amountController,
    enableRatesPreview: true,
    balanceOverride: balanceOverride,
  );
}

/// The wallet "Send" chooser, shared by the personal profits wallet and the
/// agency wallet. [onSendToMyself] null hides "Send to Myself"; when set,
/// the option still follows the panel's `enabled.self` flag from
/// [ChargeRatesBloc]. Open it with [showWalletSheet], which paints the sheet surface.
class SendOptionsSheet extends StatelessWidget {
  final VoidCallback? onSendToMyself;
  final VoidCallback onSendToUser;
  final VoidCallback onSendToShippingAgent;

  const SendOptionsSheet({
    super.key,
    this.onSendToMyself,
    required this.onSendToUser,
    required this.onSendToShippingAgent,
  });

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: context.paddingOnly(start: 18, end: 18, bottom: 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            TextWidget(
              StringManager.send.tr(),
              style: context.bodyLarge.w600.colorExt(ColorManager.textPrimary),
            ),
            16.hBox,
            if (onSendToMyself != null)
              BlocBuilder<ChargeRatesBloc, ChargeRatesState>(
                bloc: di<ChargeRatesBloc>(),
                buildWhen: (prev, curr) =>
                    prev.data?.enabled != curr.data?.enabled,
                builder: (context, state) {
                  final bool selfEnabled = state.data?.enabled.self ?? true;
                  if (!selfEnabled) return const SizedBox.shrink();
                  return Column(
                    children: [
                      SendOptionTile(
                        icon: Icons.account_circle_rounded,
                        label: AgencyStrings.sendToMyself.tr(),
                        onTap: onSendToMyself!,
                      ),
                      12.hBox,
                    ],
                  );
                },
              ),
            SendOptionTile(
              icon: Icons.person_rounded,
              label: AgencyStrings.sendToUser.tr(),
              onTap: onSendToUser,
            ),
            12.hBox,
            SendOptionTile(
              icon: Icons.local_shipping_rounded,
              label: AgencyStrings.sendToShippingAgent.tr(),
              onTap: onSendToShippingAgent,
            ),
          ],
        ),
      ),
    );
  }
}

class SendOptionTile extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const SendOptionTile({
    super.key,
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: 12.radius,
      child: Container(
        padding: context.paddingSymmetric(horizontal: 16, vertical: 16),
        decoration: BoxDecoration(
          color: ColorManager.surfaceCardColor,
          borderRadius: 12.radius,
          border: Border.all(color: ColorManager.cardBorderColor),
        ),
        child: Row(
          children: [
            Icon(icon, color: ColorManager.primary, size: 22.h),
            14.wBox,
            Expanded(
              child: TextWidget(
                label,
                style: context.bodyMedium.w600
                    .size(15)
                    .colorExt(ColorManager.textPrimary),
              ),
            ),
            Icon(Icons.arrow_forward_ios_rounded,
                size: 14.h, color: ColorManager.secondaryText),
          ],
        ),
      ),
    );
  }
}

/// Wraps the existing protected transfer UI ([UserTypeContentWidget] ->
/// [showTransferDialog]) locked to a single target type chosen from the send
/// options sheet. [sendCharge] is the actual money-movement call: the
/// personal profits wallet fires [ChargeToBloc.SendCharge]
/// (`agencies/charge_to`), the agency wallet fires
/// `ChargeDollarsForUserBloc`'s event (`agencies/charge_dollar_for_owner`,
/// debiting the AGENCY's own wallet) — same sheet, different money source.
class SendTransferSheet extends StatefulWidget {
  final int type; // 0 = shipping agency, 1 = user
  final void Function(
    BuildContext context, {
    required String targetId,
    required String type,
    required String usd,
  }) sendCharge;

  /// Overrides the balance shown/validated in the amount dialog. Null keeps
  /// the default (the personal profits balance from [ChargeRatesBloc] /
  /// the wallet balance) — the agency wallet passes its own `wallet_balance` here.
  final double? balanceOverride;

  const SendTransferSheet({
    super.key,
    required this.type,
    required this.sendCharge,
    this.balanceOverride,
  });

  @override
  State<SendTransferSheet> createState() => _SendTransferSheetState();
}

class _SendTransferSheetState extends State<SendTransferSheet> {
  late final ValueNotifier<int> _userType;
  late final TextEditingController _userIdController;
  late final TextEditingController _agencyIdController;
  late final TextEditingController _amountController;

  @override
  void initState() {
    super.initState();
    _userType = ValueNotifier<int>(widget.type);
    _userIdController = TextEditingController();
    _agencyIdController = TextEditingController();
    _amountController = TextEditingController();
  }

  @override
  void dispose() {
    _userType.dispose();
    _userIdController.dispose();
    _agencyIdController.dispose();
    _amountController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(context).viewInsets.bottom,
      ),
      child: Container(
        padding: context.paddingOnly(start: 20, end: 20, bottom: 16),
        height: ScreenUtil().screenHeight * 0.7,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            TextWidget(
              (widget.type == 1
                      ? AgencyStrings.sendToUser
                      : AgencyStrings.sendToShippingAgent)
                  .tr(),
              style: context.bodyLarge.w600.colorExt(ColorManager.textPrimary),
            ),
            12.hBox,
            const TransferNoteWidget(),
            15.hBox,
            Expanded(
              child: UserTypeContentWidget(
                userType: _userType,
                agencyIdController: _agencyIdController,
                userIdController: _userIdController,
                amountController: _amountController,
                enableRatesPreview: true,
                balanceOverride: widget.balanceOverride,
                onPressedTransfer: () {
                  widget.sendCharge(
                    context,
                    targetId: di<SearchUserAgencyBloc>().state.param?.id ?? '',
                    type: widget.type == 1 ? "user" : "agency",
                    usd: _amountController.text,
                  );
                },
                isDollarsValue: true,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Amount-entry dialog. [UserTypeContentWidget] (and therefore this function)
/// is shared by three screens: this file's own "Send" flow (personal profits,
/// charge to self/user/agency) and the agency wallet's "Send" flow — both
/// pass [enableRatesPreview] for the owner-requested balance / live coins
/// preview / confirmation step — and the unrelated charge-agency screen,
/// which keeps the original plain dialog (validate amount -> fire
/// [onPressedTransfer] immediately).
///
/// [balanceOverride], when set, replaces [ChargeRatesEntity.balanceUsd] as
/// the balance shown and validated against — the agency wallet passes its
/// own `wallet_balance` here since `agencies/charge-rates` only ever reports
/// the caller's PERSONAL balance.
void showTransferDialog(
    BuildContext context,
    AgencySmallParam param,
    String? dialogSubTitle,
    String type,
    void Function() onPressedTransfer,
    TextEditingController amountController,
    {bool enableRatesPreview = false, double? balanceOverride}) {
  bool isValidAmount(String text) {
    // Remove any spaces
    final trimmed = text.trim();

    // Try converting to a number
    final value = double.tryParse(trimmed);

    // Check: not null, greater than 0
    return value != null && value > 0;
  }

  void fireTransfer() {
    final bloc = di<SearchUserAgencyBloc>();
    bloc.add(UserSelectedEvent(amount: amountController.text));
    onPressedTransfer.call();
  }

  Future<void> handleRatesPreviewTransferTap() async {
    final String amountText = amountController.text.trim();
    if (amountText.isEmpty || !isValidAmount(amountText)) {
      AppToast.error(context, AgencyStrings.pleaseEnterQuantity.tr());
      return;
    }

    // Re-fetch right before confirming: the panel may have changed the rate
    // since this dialog opened, so the number the user confirms against is
    // always the latest one.
    final ChargeRatesBloc ratesBloc = di<ChargeRatesBloc>();
    final Future<ChargeRatesState> refreshed = ratesBloc.stream.firstWhere(
      (s) => s.reqState.isLoaded || s.reqState.isError,
    );
    ratesBloc.add(const GetChargeRatesEvent());
    await refreshed;
    if (!context.mounted) return;

    final double amount = double.parse(amountText);
    final ChargeRatesEntity? rates = ratesBloc.state.data;
    final double? balance = balanceOverride ??
        rates?.balanceUsd ??
        _walletUsd();
    final num? minimum = rates?.minimums.forType(type);
    final num? rate = rates?.rates.forType(type);

    if (balance != null && amount > balance) {
      AppToast.error(context, AgencyStrings.insufficientBalanceForTransfer.tr());
      return;
    }
    if (minimum != null && amount < minimum) {
      AppToast.error(context, AgencyStrings.amountBelowMinWithdraw
              .tr(namedArgs: {'min': '$minimum'}));
      return;
    }

    final String coinsText = rate == null ? '—' : AppNum.full((amount * rate).round());
    final String messageTemplate = type == 'self'
        ? AgencyStrings.confirmSelfTransferMessage
        : type == 'agency'
            ? AgencyStrings.confirmSendToAgencyMessage
            : AgencyStrings.confirmSendToUserMessage;

    AppDialog.open(
      context: context,
      builder: (_) => AppDialog.animated(
        title: StringManager.confirmation.tr(),
        // the figures in full with grouping, the dollar sign before the amount, each kept left to right inside an Arabic sentence
        description: messageTemplate.tr(namedArgs: {
          'amount': _ltr('\$${AppNum.full(amountText, maxFractionDigits: 2)}'),
          'coins': _ltr(coinsText),
        }),
        conText: StringManager.confirm.tr(),
        onTap: () {
          // Pop the confirmation, then the amount dialog underneath it, and
          // only then fire the transfer — Cancel (the dialog's default
          // action) closes with zero network calls.
          Navigator.of(context).pop();
          Navigator.of(context).pop();
          fireTransfer();
        },
      ),
    );
  }

  AppDialog.open(
    context: context,
    builder: (_) {
      return Dialog(
        backgroundColor: ColorManager.surfaceCardColor,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.lg)),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                _buildDialogHeader(param, context),
                5.hBox,
                enableRatesPreview
                    ? _AmountInputWithPreview(
                        controller: amountController,
                        dialogSubTitle: dialogSubTitle,
                        rateKind: type,
                        balanceOverride: balanceOverride,
                      )
                    : _buildAmountInput(amountController, dialogSubTitle, context),
                20.hBox,
                Center(
                  child: AppButton.styled(
                    onPressed: enableRatesPreview
                        ? handleRatesPreviewTransferTap
                        : () {
                            if (amountController.text.isEmpty ||
                                !isValidAmount(amountController.text)) {
                              AppToast.error(context, AgencyStrings.pleaseEnterQuantity.tr());
                              return;
                            }
                            fireTransfer();
                          },
                    title: AgencyStrings.transfer.tr(),
                    height: 55.h,
                    width: 200.w,
                    elevation: 0,
                    backgroundColor: ColorManager.primary,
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

Widget _buildDialogHeader(AgencySmallParam param, BuildContext context) {
  return Row(
    crossAxisAlignment: CrossAxisAlignment.center,
    children: [
      UserImage(
        shape: AvatarShape.person,
        borderRadius: 50.radius,
        imageSize: 60.h,
        displayName: param.name ?? '',
        image: EndPoints.getImage(param.image ?? ''),
      ),
      10.wBox,
      Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ConstrainedBox(
            constraints: BoxConstraints(maxWidth: 170.w, minWidth: 1.w),
            child: TextWidget(
              param.name ?? '',
              overflow: TextOverflow.ellipsis,
              style: context.bodyMedium.w600
                  .size(14)
                  .colorExt(ColorManager.textPrimary),
            ),
          ),
          5.hBox,
          DecoratedIdView(animate: false, value: param.id ?? '', color: param.imageColorEntity?.color, animation: param.imageColorEntity?.animation, copyable: true != false, textStyle: context.bodyMedium
                .size(11)
                .w500
                .colorExt(ColorManager.secondaryText), plainColor: ColorManager.secondaryText, mainAxisAlignment: MainAxisAlignment.start),
        ],
      ),
    ],
  );
}

Widget _buildAmountInput(TextEditingController controller,
    String? dialogSubTitle, BuildContext context) {
  return Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      TextWidget(
        dialogSubTitle ?? AgencyStrings.theAmountOfDollars,
        style: context.bodyMedium
            .size(12)
            .colorExt(ColorManager.secondaryText),
      ),
      5.hBox,
      AppTextField.styled(
        label: TextWidget(
          AgencyStrings.amount.tr(),
          style: context.bodyLarge
              .colorExt(ColorManager.secondaryText),
        ),
        inputFormatters: [
          FilteringTextInputFormatter.digitsOnly,
        ],
        enabledBorder: UnderlineInputBorder(
            borderSide: BorderSide(color: AppRole.border)),
        focusedBorder: UnderlineInputBorder(
            borderSide: BorderSide(color: AppRole.success)),
        errorBorder: UnderlineInputBorder(
            borderSide: BorderSide(color: AppRole.danger)),
        AgencyStrings.amountYouWantToTransfer.tr(),
        controller: controller,
        keyboardType: TextInputType.number,
        hintStyle: context.bodyMedium.size(16).colorExt(ColorManager.secondaryText),
      ),
    ],
  );
}

/// Wraps [_buildAmountInput] with the available USD balance above it and the
/// live "= Y coins" preview below it, so all three send targets share one
/// balance/preview presentation. Rebuilds on every keystroke (the controller)
/// and whenever [ChargeRatesBloc] gets a fresh snapshot.
class _AmountInputWithPreview extends StatefulWidget {
  final TextEditingController controller;
  final String? dialogSubTitle;
  final String rateKind;
  final double? balanceOverride;

  const _AmountInputWithPreview({
    required this.controller,
    required this.dialogSubTitle,
    required this.rateKind,
    this.balanceOverride,
  });

  @override
  State<_AmountInputWithPreview> createState() =>
      _AmountInputWithPreviewState();
}

class _AmountInputWithPreviewState extends State<_AmountInputWithPreview> {
  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_onAmountChanged);
  }

  void _onAmountChanged() => setState(() {});

  @override
  void dispose() {
    widget.controller.removeListener(_onAmountChanged);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<ChargeRatesBloc, ChargeRatesState>(
      bloc: di<ChargeRatesBloc>(),
      builder: (context, ratesState) {
        final ChargeRatesEntity? rates = ratesState.data;
        final double? balance = widget.balanceOverride ??
            rates?.balanceUsd ??
            _walletUsd();
        final num? rate = rates?.rates.forType(widget.rateKind);
        final double amount =
            double.tryParse(widget.controller.text.trim()) ?? 0;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (balance != null) ...[
              TextWidget(
                AgencyStrings.availableBalance.tr(),
                style: context.bodySmall.colorExt(ColorManager.secondaryText),
              ),
              4.hBox,
              TextWidget(
                walletUsdText(balance),
                isTranslate: false,
                style: context.bodyMedium.w700
                    .size(16)
                    .colorExt(ColorManager.textPrimary),
              ),
              10.hBox,
            ],
            _buildAmountInput(widget.controller, widget.dialogSubTitle, context),
            6.hBox,
            TextWidget(
              rate == null || amount <= 0
                  ? AgencyStrings.coinsPreviewUnavailable.tr()
                  : AgencyStrings.coinsPreviewLabel.tr(namedArgs: {
                      'coins': _ltr(AppNum.full((amount * rate).round())),
                    }),
              style: context.bodyMedium.w600
                  .size(13)
                  .colorExt(ColorManager.primary),
            ),
          ],
        );
      },
    );
  }
}

class TransferNoteWidget extends StatelessWidget {
  const TransferNoteWidget({super.key});

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Image.asset(AgencyAssets.notification, scale: 3.5),
        10.wBox,
        Flexible(
          child: TextWidget(
            AgencyStrings.transferNote.tr(),
            maxLines: 3,
            style: context.bodyMedium
                .size(12)
                .colorExt(ColorManager.secondaryText),
            overflow: TextOverflow.visible,
          ),
        ),
      ],
    );
  }
}

class UserTypeContentWidget extends StatefulWidget {
  final ValueNotifier<int> userType;
  final TextEditingController agencyIdController;
  final TextEditingController userIdController;
  final TextEditingController amountController;
  final void Function() onPressedTransfer;
  final String? dialogSubTitle;
  final bool isDollarsValue;

  /// Opt-in for the unified send flow's balance / live coins preview /
  /// confirmation step in [showTransferDialog]. The (unrelated)
  /// charge-agency screen must keep its original plain amount dialog — so
  /// this defaults to false and is only set true from a "Send" flow.
  final bool enableRatesPreview;

  /// Forwarded to [showTransferDialog] — see its doc for why the agency
  /// wallet needs this.
  final double? balanceOverride;

  const UserTypeContentWidget({
    super.key,
    required this.userType,
    required this.agencyIdController,
    required this.userIdController,
    required this.amountController,
    required this.onPressedTransfer,
    required this.isDollarsValue,
    this.dialogSubTitle,
    this.enableRatesPreview = false,
    this.balanceOverride,
  });

  @override
  State<UserTypeContentWidget> createState() => _UserTypeContentWidgetState();
}

class _UserTypeContentWidgetState extends State<UserTypeContentWidget> {
  final searchBloc = di<SearchUserAgencyBloc>();

  void _handleTransferPressed(BuildContext context,
      {required String id,
      String? uid,
      required String name,
      required String image,
      String? idImage,
      String? specialId,
      ImageColorEntity? imageColorEntity,
      required int userTypeValue,
      String? dialogSubTitle}) {
    final bloc = di<SearchUserAgencyBloc>();
    bloc.add(UserSelectedEvent(
        param: SearchUserAgencyParam(
      name: name,
      id: id,
      uid: uid,
      image: image,
      type: widget.userType.value == 1 ? 'user' : 'agency',
    )));
    showTransferDialog(
        context,
        AgencySmallParam(
          id: uid ?? id,
          name: name,
          image: image,
          idImage: idImage,
          imageColorEntity: imageColorEntity,
          specialId: specialId,
        ),
        dialogSubTitle,
        userTypeValue == 1 ? "user" : "agency",
        widget.onPressedTransfer,
        widget.amountController,
        enableRatesPreview: widget.enableRatesPreview,
        balanceOverride: widget.balanceOverride);
  }

  @override
  void initState() {
    searchBloc.add(const SearchUserEvent(id: ''));
    searchBloc.add(const SearchAgencyEvent(id: ''));

    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      child: ValueListenableBuilder<int>(
        valueListenable: widget.userType,
        builder: (context, type, _) {
          return IndexedStack(
            index: type,
            children: [
              // Agency Search View
              _UserInputListView(
                controller: widget.agencyIdController,
                hint: AgencyStrings.agencyID.tr(),
                label: AgencyStrings.agencyID.tr(),
                onChanged: (value) =>
                    searchBloc.add(SearchAgencyEvent(id: value ?? '-1')),
                buildList: SizedBox(
                  height: ScreenUtil().screenHeight * 0.28,
                  child:
                      BlocBuilder<SearchUserAgencyBloc, SearchUserAgencyStates>(
                    bloc: searchBloc,
                    buildWhen: (prev, curr) =>
                        prev.agenciesRequestState !=
                            curr.agenciesRequestState ||
                        prev.agencies != curr.agencies,
                    builder: (context, state) {
                      return AppAsyncView(
                        title: AgencyStrings.noDataAvailable,
                        subTitle: '',
                        childEmpty: const AppEmptyState(
                          title: AgencyStrings.noDataAvailable,
                        ),
                        reqState: state.agenciesRequestState,
                        child: ListView.builder(
                          padding: EdgeInsets.zero,
                          shrinkWrap: true,
                          itemCount: state.agencies?.length ?? 0,
                          itemBuilder: (context, index) {
                            final agency = state.agencies![index];

                            return PlaceView(
                              'charge.shipping_cards',
                              args: {
                              'agent': agency.toShippingAgentMap(),
                              'isDollarsValue': widget.isDollarsValue,
                              'onTransfer': () => _handleTransferPressed(context,
                                  id: agency.id.toString(),
                                  name: agency.name,
                                  image: agency.image,
                                  userTypeValue: type,
                                  dialogSubTitle: widget.dialogSubTitle),
                              },
                            );
                          },
                        ),
                      );
                    },
                  ),
                ),
              ),

              // User Search View
              _UserInputListView(
                controller: widget.userIdController,
                hint: AgencyStrings.pleaseEnterID.tr(),
                label: AgencyStrings.userID.tr(),
                onChanged: (value) =>
                    searchBloc.add(SearchUserEvent(id: value ?? '-1')),
                buildList: SizedBox(
                  height: ScreenUtil().screenHeight * 0.28,
                  child:
                      BlocBuilder<SearchUserAgencyBloc, SearchUserAgencyStates>(
                    bloc: searchBloc,
                    buildWhen: (prev, curr) =>
                        prev.usersRequestState != curr.usersRequestState ||
                        prev.users != curr.users,
                    builder: (context, state) {
                      return AppAsyncView(
                        title: AgencyStrings.noDataAvailable,
                        subTitle: '',
                        childEmpty: const AppEmptyState(
                          title: AgencyStrings.noDataAvailable,
                        ),
                        reqState: state.usersRequestState,
                        child: ListView.builder(
                          padding: EdgeInsets.zero,
                          shrinkWrap: true,
                          itemCount: state.users?.length ?? 0,
                          itemBuilder: (context, index) {
                            if ((state.users ?? []) != []) {
                              final user = state.users?[index];
                              if (user == null) return const SizedBox.shrink();
                              return SearchUserRow(
                                user: UserEntity(
                                  profile: UserProfileEntity(image: user.image),
                                  name: user.name,
                                  id: user.id,
                                  extras: UserExtras.none.merge({'level': user.level, 'uid': user.uid, 'color_name': user.coloredName, ...idLookFields(user.imageColorEntity, user.idImage)}, const <String>{}),
                                  // vip:VipCenterEntity(colorName: user.coloredName)
                                ),
                                endIcon: Column(
                                  children: [
                                    AppButton.styled(
                                      title: AgencyStrings.transfer.tr(),
                                      onPressed: () {
                                        _handleTransferPressed(context,
                                            uid: user.uid.toString(),
                                            id: user.id.toString(),
                                            name: user.name,
                                            image: user.image,
                                            imageColorEntity:
                                                user.imageColorEntity,
                                            idImage: user.idImage ?? '',
                                            specialId: user.idImage ?? '',
                                            userTypeValue: type,
                                            dialogSubTitle:
                                                widget.dialogSubTitle);
                                      },
                                      isFittedBox: false,
                                      padding: EdgeInsets.zero,
                                      paddingButton: EdgeInsets.zero,
                                      width: 70.w,
                                      height: 25.h,
                                      fontSize: 12,
                                    ),
                                  ],
                                ),
                              );
                            } else {
                              return const SizedBox();
                            }
                          },
                        ),
                      );
                    },
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _UserInputListView extends StatelessWidget {
  final TextEditingController controller;
  final String label;
  final String hint;
  final dynamic Function(String?) onChanged;
  final Widget buildList;

  _UserInputListView({
    required this.controller,
    required this.label,
    required this.hint,
    required this.onChanged,
    required this.buildList,
  });

  Timer? _debounce;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        AppTextField.styled(
          '',
          label: TextWidget(
            label,
            style: context.bodyLarge.colorExt(
              ColorManager.textPrimary.withValues(alpha: 0.45),
            ),
          ),
          enabledBorder: UnderlineInputBorder(
            borderSide: BorderSide(color: ColorManager.cardBorderColor),
          ),
          focusedBorder: UnderlineInputBorder(
            borderSide: BorderSide(color: ColorManager.primary),
          ),
          errorBorder: UnderlineInputBorder(
            borderSide: BorderSide(color: AppRole.danger),
          ),
          controller: controller,
          hintStyle: context.bodyMedium.size(16).colorExt(ColorManager.secondaryText),
          onChanged: (p0) {
            if (_debounce?.isActive ?? false) _debounce?.cancel();
            _debounce = Timer(const Duration(milliseconds: 500), () {
              onChanged.call(p0);
            });
          },
          keyboardType: TextInputType.visiblePassword,
          autocorrect: false,
          enableSuggestions: false,
        ),
        15.hBox,
        buildList
      ],
    );
  }
}

/// The signed-in user's dollar balance as the wallet last confirmed it; null
/// until it is known.
double? _walletUsd() {
  final snapshot = PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot').value;
  return snapshot?['loaded'] == true ? (snapshot?['userUsd'] as double?) : null;
}
