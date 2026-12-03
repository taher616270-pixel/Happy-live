import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/user_image.dart';
import 'package:general/src/features/payment_gateways/charge_agency_end_points.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/charge_picker_parts.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/widgets/charge_agency_widgets.dart';

/// The one the agent picked to charge: the `users.id` (or the agency's id) the charge goes by, and what the agent sees of him.
/// The number on a card (`shown`, a public uid or a worn special id) is for finding a person and is never sent.
class ChargePick {
  const ChargePick({required this.id, required this.name, required this.shown, required this.image});
  final String id;
  final String name;
  final String shown;
  final String image;
}

/// What the charge screen reads as `pickedId`: the `id` of the pick, null while nobody is picked.
final ValueNotifier<ChargePick?> chargePicked = ValueNotifier<ChargePick?>(null);

/// The people of one search by [id]: `type` is `user` or `agency`, as the search call takes it.
typedef ChargeTargetSearch = Future<List<ChargePick>> Function(String type, String id);

Future<List<ChargePick>> searchChargeTargets(String type, String id) async {
  final response = await di<DioFactory>().post(ChargeAgencyEndPoints.searchTarget, data: {'type': type, 'id': id});
  final data = response.data is Map ? (response.data as Map)['data'] : null;
  final rows = data is Map ? data[type] : null;
  if (rows is! List) return const [];
  return [
    for (final r in rows)
      if (r is Map && r['id'] != null)
        ChargePick(
          id: r['id'].toString(),
          name: (r['name'] ?? '').toString(),
          shown: (type == 'user' ? (r['uid'] ?? r['id']) : r['id']).toString(),
          image: (r['image'] ?? '').toString(),
        ),
  ];
}

/// The charge target of the charge-agency screen, drawn by this feature alone: a search by the shown ID, the person picked, a whole coin
/// count, a confirm, then the screen's own send. Entry `charge_agency` of the `charge.target` place; it comes after any other feature's
/// entry (order 100), so a feature that brings its own picker is the one the screen draws and reads, and this one never doubles it.
final PlaceEntry chargeAgencyTargetPicker = PlaceEntry(
  id: 'charge_agency',
  order: 100,
  data: {
    'pickedId': () => chargePicked.value?.id,
    'builder': (BuildContext context, Map<String, Object?> args) => ChargeTargetPicker(
          userType: args['userType'] as ValueNotifier<int>,
          searchController: args['userIdController'] as TextEditingController,
          amountController: args['amountController'] as TextEditingController,
          onTransfer: args['onTransfer'] as VoidCallback,
          balance: AppNum.toInt64OrNull(args['balance']),
          showButton: args['showButton'] != false,
        ),
  },
);

class ChargeTargetPicker extends StatefulWidget {
  const ChargeTargetPicker({
    super.key,
    required this.userType,
    required this.searchController,
    required this.amountController,
    required this.onTransfer,
    this.search = searchChargeTargets,
    this.balance,
    this.showButton = true,
  });

  /// 0 the shipping agents, 1 the users (the screen's switcher).
  final ValueNotifier<int> userType;
  final TextEditingController searchController;
  final TextEditingController amountController;
  final VoidCallback onTransfer;
  final ChargeTargetSearch search;

  /// The agent's balance, when the screen knows it: the amount is held to it and the balance after the transfer is shown. The server stays the judge.
  final int? balance;

  /// False when the screen draws the send button itself (a fixed bar under the page) and calls [confirmChargeTransfer].
  final bool showButton;

  @override
  State<ChargeTargetPicker> createState() => _ChargeTargetPickerState();
}

class _ChargeTargetPickerState extends State<ChargeTargetPicker> {
  Timer? _debounce;
  List<ChargePick> _found = const [];
  bool _searching = false;
  bool _failed = false;
  int _generation = 0;

  String get _type => widget.userType.value == 1 ? 'user' : 'agency';

  @override
  void initState() {
    super.initState();
    // a pick belongs to the screen that made it: opening the screen again starts with nobody picked
    chargePicked.value = null;
    widget.searchController.addListener(_onText);
    widget.userType.addListener(_onTypeChanged);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    widget.searchController.removeListener(_onText);
    widget.userType.removeListener(_onTypeChanged);
    WidgetsBinding.instance.addPostFrameCallback((_) => chargePicked.value = null);
    super.dispose();
  }

  void _onTypeChanged() {
    chargePicked.value = null;
    widget.amountController.clear();
    if (widget.searchController.text.isNotEmpty) widget.searchController.clear();
    setState(() => _found = const []);
  }

  void _onText() {
    final text = widget.searchController.text.trim();
    _debounce?.cancel();
    if (chargePicked.value != null && text != chargePicked.value!.shown) chargePicked.value = null;
    if (text.isEmpty) {
      chargePicked.value = null;
      if (mounted) setState(() { _found = const []; _failed = false; _searching = false; });
      return;
    }
    if (chargePicked.value != null) return;
    _debounce = Timer(const Duration(milliseconds: 400), () => _run(text));
  }

  Future<void> _run(String text) async {
    final mine = ++_generation;
    setState(() { _searching = true; _failed = false; });
    try {
      final found = await widget.search(_type, text);
      if (!mounted || mine != _generation) return;
      setState(() { _found = found; _searching = false; });
    } catch (_) {
      if (!mounted || mine != _generation) return;
      setState(() { _found = const []; _searching = false; _failed = true; });
    }
  }

  void _pick(ChargePick p) {
    chargePicked.value = p;
    widget.searchController.text = p.shown;
    setState(() => _found = const []);
  }

  void _confirm(ChargePick p) => confirmChargeTransfer(context, p, widget.amountController.text.trim(), widget.balance, widget.onTransfer);

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<ChargePick?>(
      valueListenable: chargePicked,
      builder: (context, picked, _) => ValueListenableBuilder<int>(
        valueListenable: widget.userType,
        builder: (context, type, _) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            AppTextField.styled(
              (type == 1 ? ChargeAgencyStrings.pleaseEnterUserId : ChargeAgencyStrings.pleaseEnterAgencyId).tr(),
              label: TextWidget(
                (type == 1 ? ChargeAgencyStrings.userId : ChargeAgencyStrings.agencyId).tr(),
                style: context.bodyLarge.colorExt(ColorManager.secondaryText),
              ),
              controller: widget.searchController,
              keyboardType: TextInputType.visiblePassword,
              autocorrect: false,
              enableSuggestions: false,
              hintStyle: context.bodyMedium.size(16).colorExt(ColorManager.secondaryText),
            ),
            10.hBox,
            if (picked == null) ...[
              if (_searching)
                const AppLoading.inline()
              else if (_failed)
                _Note(ChargeAgencyStrings.searchFailed)
              else if (_found.isEmpty && widget.searchController.text.trim().isNotEmpty)
                _Note(ChargeAgencyStrings.noResults)
              else
                for (final p in _found)
                  InkWell(
                    key: ValueKey('charge_pick_${p.id}'),
                    onTap: () => _pick(p),
                    child: Padding(padding: context.paddingSymmetric(vertical: 6), child: _PickRow(pick: p)),
                  ),
            ] else ...[
              AppCard(
                padding: EdgeInsets.all(AppSpace.md.w),
                child: _PickRow(pick: picked),
              ),
              AppSpace.lg.hBox,
              AnimatedBuilder(
                animation: widget.amountController,
                builder: (context, _) => ChargeAmountSection(controller: widget.amountController, balance: widget.balance),
              ),
              if (widget.showButton) ...[
                AppSpace.xl.hBox,
                AppButton(
                  key: const ValueKey('charge_transfer_button'),
                  label: ChargeAgencyStrings.transfer,
                  onPressed: () => _confirm(picked),
                ),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

/// The confirm of a transfer: who gets it, how many coins and (when the balance is known) what is left. The send runs only on the confirm.
void confirmChargeTransfer(BuildContext context, ChargePick p, String amount, int? balance, VoidCallback onTransfer) {
  if (!chargeAmountValid(amount)) {
    AppToast.error(context, ChargeAgencyStrings.pleaseEnterQuantity.tr());
    return;
  }
  final coins = AppNum.toInt64(amount);
  final held = balance;
  AppDialog.open(
    context: context,
    builder: (dialogContext) => AppDialog.animated(
      title: ChargeAgencyStrings.confirmTransfer.tr(),
      onTap: () {
        Navigator.pop(dialogContext);
        onTransfer();
      },
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          _PickRow(pick: p),
          AppSpace.md.hBox,
          TextWidget(
            ChargeAgencyStrings.coinsToSend.tr(namedArgs: {'coins': amount}),
            style: context.bodyMedium.w700.colorExt(AppRole.textPrimary),
          ),
          if (held != null && coins <= held) ...[
            AppSpace.xs.hBox,
            TextWidget(
              '${ChargeAgencyStrings.balanceAfterTransfer.tr()}: ${chargeCoinText(held - coins)}',
              isTranslate: false,
              style: context.bodySmall.colorExt(AppRole.textSecondary),
            ),
          ],
        ],
      ),
    ),
  );
}

class _Note extends StatelessWidget {
  const _Note(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
        padding: context.paddingSymmetric(vertical: 12),
        child: Center(child: TextWidget(text.tr(), style: context.bodyMedium.colorExt(ColorManager.secondaryText))),
      );
}

class _PickRow extends StatelessWidget {
  const _PickRow({required this.pick});
  final ChargePick pick;

  @override
  Widget build(BuildContext context) => Row(
        children: [
          UserImage(borderRadius: 50.radius, imageSize: 48.h, displayName: pick.name, image: pick.image.isEmpty ? '' : EndPoints.getImage(pick.image)),
          10.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(pick.name, isTranslate: false, overflow: TextOverflow.ellipsis, style: context.bodyMedium.w600.size(14).colorExt(ColorManager.textPrimary)),
                4.hBox,
                // "ID" is the English term in every language
                TextWidget('ID: ${pick.shown}', isTranslate: false, style: context.bodyMedium.size(12).colorExt(ColorManager.secondaryText)),
              ],
            ),
          ),
        ],
      );
}
