import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/attempt_key.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_format.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_widgets.dart';

/// The transfer, from one ID field (owner 2026-11-18): what is typed is a person's UID, a charging agency's number, or the agent himself, and the server says which.
/// Whoever it is (a person, an agency, the agent himself) gets coins of the agency: this wallet spends its own coins and nothing else (owner 2026-11-21: the
/// agent's dollars as a host are his host wallet's, inside his agency page, never this one's). When the ID is two things the agent chooses.
/// The server judges every transfer again: the answer of the resolve is a lookup, not a permission.
class TransferScreen extends StatefulWidget {
  const TransferScreen({super.key, required this.gateway, this.resolveDelay = const Duration(milliseconds: 400)});

  final AgencyWalletGateway gateway;
  final Duration resolveDelay;

  @override
  State<TransferScreen> createState() => _TransferScreenState();
}

class _TransferScreenState extends State<TransferScreen> {
  final TextEditingController _id = TextEditingController();
  final TextEditingController _amount = TextEditingController();
  Timer? _timer;
  int _ask = 0;
  bool _searching = false;
  bool _notFound = false;
  bool _failed = false;
  List<ResolveMatch> _matches = const [];
  ResolveMatch? _picked;
  String? _balance;
  bool _sending = false;
  final AttemptKey _key = AttemptKey();

  static final RegExp _typed = RegExp(r'^[A-Za-z0-9]{1,20}$');
  static final RegExp _whole = RegExp(r'^[1-9][0-9]{0,15}$');

  @override
  void initState() {
    super.initState();
    unawaited(_loadBalance());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _id.dispose();
    _amount.dispose();
    super.dispose();
  }

  Future<void> _loadBalance() async {
    try {
      final o = await widget.gateway.withdrawOverview();
      if (mounted) setState(() => _balance = o.balance);
    } catch (e) {
      Methods.printLog('agency wallet: the balance line is left out ($e); the server still judges the transfer');
    }
  }

  void _onId(String text) {
    _timer?.cancel();
    setState(() {
      _matches = const [];
      _picked = null;
      _notFound = false;
      _failed = false;
      _amount.clear();
    });
    final typed = text.trim();
    if (!_typed.hasMatch(typed)) return;
    _timer = Timer(widget.resolveDelay, () => _resolve(typed));
  }

  Future<void> _resolve(String typed) async {
    final mine = ++_ask;
    setState(() => _searching = true);
    try {
      final found = await widget.gateway.resolve(typed);
      if (!mounted || mine != _ask) return;
      setState(() {
        _searching = false;
        _matches = found;
        _notFound = found.isEmpty;
        if (found.length == 1) _choose(found.first);
      });
    } catch (_) {
      if (!mounted || mine != _ask) return;
      setState(() {
        _searching = false;
        _failed = true;
      });
    }
  }

  void _choose(ResolveMatch m) {
    _picked = m;
    _amount.clear();
  }

  static bool _exceeds(String typed, String limit) {
    final a = limit.replaceFirst(RegExp(r'^0+(?=\d)'), '');
    return typed.length > a.length || (typed.length == a.length && typed.compareTo(a) > 0);
  }

  /// What was typed, as the digits that are sent (the coins field writes its thousands).
  String get _digits => _amount.text.replaceAll(',', '').trim();

  bool get _amountOk {
    final m = _picked;
    final text = _digits;
    if (m == null || m.frozen) return false;
    return _whole.hasMatch(text) && (_balance == null || !_exceeds(text, _balance!));
  }

  Future<void> _send() async {
    final m = _picked;
    if (m == null || !_amountOk || _sending) return;
    setState(() => _sending = true);
    final key = _key.of('${m.kind.name}|${m.ref}|$_digits');
    try {
      await widget.gateway.transferCoins(kind: m.kind, ref: m.ref, amount: _digits, idempotencyKey: key);
      _key.settled();
      if (!mounted) return;
      AppToast.success(context, AgencyWalletStrings.transferSent.tr());
      Navigator.of(context).pop(true);
    } catch (e) {
      _key.settled(e);
      if (!mounted) return;
      setState(() => _sending = false);
      AppToast.error(context, failureText(e, AgencyWalletStrings.transferFailed));
    }
  }

  String _kindLabel(ResolveKind k) => switch (k) {
        ResolveKind.self => AgencyWalletStrings.kindSelf,
        ResolveKind.user => AgencyWalletStrings.kindUser,
        ResolveKind.agency => AgencyWalletStrings.kindAgency,
      }
          .tr();

  Widget _who(ResolveMatch m, {VoidCallback? onTap, bool selected = false}) {
    final picture = m.person ? UserImage(shape: AvatarShape.person, image: m.image, imageSize: 48.w) : EntityImage(image: m.image, size: 48.w, name: m.name);
    return AppCard(
      key: ValueKey('transfer_match_${m.kind.name}'),
      padding: EdgeInsets.all(AppSpace.md.w),
      onTap: onTap,
      child: Row(children: [
        picture,
        SizedBox(width: AppSpace.md.w),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(m.name, style: AppText.title(context), maxLines: 1, overflow: TextOverflow.ellipsis),
            Text(m.person ? AgencyWalletStrings.uidLine.tr(namedArgs: {'uid': m.uid}) : AgencyWalletStrings.agencyIdLine.tr(namedArgs: {'id': m.ref}), textDirection: TextDirection.ltr, style: AppText.caption(context, color: AppRole.textSecondary)),
          ]),
        ),
        AppMiniLabel(label: _kindLabel(m.kind), tone: m.frozen ? AppMiniLabelTone.warning : AppMiniLabelTone.accent),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final m = _picked;
    return AppScaffold(
      title: AgencyWalletStrings.transferTitle.tr(),
      bottomNavigationBar: m == null
          ? null
          : SafeArea(
              child: Padding(
                padding: EdgeInsets.all(AppSpace.lg.w),
                child: AppButton(
                  key: const ValueKey('transfer_send'),
                  label: (_sending ? AgencyWalletStrings.sending : AgencyWalletStrings.confirmTransferButton).tr(),
                  isLoading: _sending,
                  onPressed: _amountOk && !_sending ? _send : null,
                ),
              ),
            ),
      body: ListView(
        padding: EdgeInsets.all(AppSpace.lg.w),
        children: [
          AppTextField(
            key: const ValueKey('transfer_id'),
            controller: _id,
            keyboardType: TextInputType.visiblePassword,
            autocorrect: false,
            enableSuggestions: false,
            label: AgencyWalletStrings.idLabel.tr(),
            hint: AgencyWalletStrings.idHint.tr(),
            errorText: _notFound ? AgencyWalletStrings.nothingFound.tr() : null,
            onChanged: _onId,
          ),
          SizedBox(height: AppSpace.lg.h),
          if (_searching) const AppSkeleton(height: 72, radius: AppRadius.md),
          if (_failed) Text(AgencyWalletStrings.loadFailed.tr(), style: AppText.body(context, color: AppRole.dangerText)),
          if (_matches.length > 1) ...[
            Text(AgencyWalletStrings.chooseWho.tr(), style: AppText.title(context)),
            SizedBox(height: AppSpace.sm.h),
            for (final c in _matches) ...[
              _who(c, onTap: () => setState(() => _choose(c)), selected: _picked == c),
              SizedBox(height: AppSpace.sm.h),
            ],
          ],
          if (m != null) ...[
            if (_matches.length == 1) _who(m),
            if (m.frozen) ...[
              SizedBox(height: AppSpace.md.h),
              Text(AgencyWalletStrings.agencyFrozen.tr(), key: const ValueKey('transfer_frozen'), style: AppText.body(context, color: AppRole.dangerText)),
            ] else
              _coinsForm(context),
          ],
        ],
      ),
    );
  }

  Widget _banner(BuildContext context) {
    final (Color fill, Color ink) = const AppMiniLabel(label: '', tone: AppMiniLabelTone.info).colors;
    return Container(
      key: const ValueKey('transfer_banner_agency'),
      padding: EdgeInsets.all(AppSpace.md.w),
      decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(AppRadius.md.r)),
      child: Row(children: [
        Icon(Icons.storefront_outlined, color: ink, size: 22.w),
        SizedBox(width: AppSpace.md.w),
        Expanded(child: Text(AgencyWalletStrings.deductedFromAgency.tr(), style: AppText.body(context, color: ink))),
      ]),
    );
  }

  Widget _beforeAfter(BuildContext context, {required Widget before, Widget? after, required String beforeLabel, required String afterLabel}) {
    return AppCard(
      key: const ValueKey('transfer_before_after'),
      padding: EdgeInsets.all(AppSpace.md.w),
      child: Column(children: [
        Row(children: [Expanded(child: Text(beforeLabel.tr(), style: AppText.caption(context, color: AppRole.textSecondary))), Flexible(child: before)]),
        if (after != null) ...[
          SizedBox(height: AppSpace.sm.h),
          Row(children: [Expanded(child: Text(afterLabel.tr(), style: AppText.caption(context, color: AppRole.textSecondary))), Flexible(child: after)]),
        ],
      ]),
    );
  }

  Widget _coinsForm(BuildContext context) {
    final text = _digits;
    final over = _whole.hasMatch(text) && _balance != null && _exceeds(text, _balance!);
    final valid = _whole.hasMatch(text) && !over;
    return Padding(
      padding: EdgeInsets.only(top: AppSpace.lg.h),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        _banner(context),
        SizedBox(height: AppSpace.md.h),
        if (_balance != null)
          _beforeAfter(
            context,
            beforeLabel: AgencyWalletStrings.balanceBefore,
            before: CoinAmount(_balance, size: 16, iconSize: 16),
            afterLabel: AgencyWalletStrings.balanceAfterLine,
            after: valid ? CoinAmount(minusText(_balance!, text), size: 16, iconSize: 16) : null,
          ),
        SizedBox(height: AppSpace.md.h),
        AppTextField(
          key: const ValueKey('transfer_amount'),
          controller: _amount,
          label: AgencyWalletStrings.coinsToSend.tr(),
          keyboardType: TextInputType.number,
          inputFormatters: [LengthLimitingTextInputFormatter(21), const _ThousandsFormatter()],
          errorText: over ? AgencyWalletStrings.amountExceedsAvailable.tr() : null,
          onChanged: (_) => setState(() {}),
        ),
        SizedBox(height: AppSpace.sm.h),
        Wrap(
          spacing: AppSpace.sm.w,
          children: [
            for (final q in const ['10000', '50000', '100000', '500000'])
              GestureDetector(
                key: ValueKey('transfer_quick_$q'),
                onTap: () => setState(() => _amount.text = AppNum.full(q)),
                child: AppChip(label: AppNum.full(q), tone: AppChipTone.neutral),
              ),
          ],
        ),
      ]),
    );
  }
}

/// Writes the coins typed with their thousands (`50,000`) as they are typed; what is sent is the digits only.
class _ThousandsFormatter extends TextInputFormatter {
  const _ThousandsFormatter();

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final digits = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isEmpty) return const TextEditingValue();
    final out = AppNum.full(digits);
    return TextEditingValue(text: out, selection: TextSelection.collapsed(offset: out.length));
  }
}
