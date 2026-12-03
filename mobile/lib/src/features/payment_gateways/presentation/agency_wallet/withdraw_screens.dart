import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/attempt_key.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_format.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_widgets.dart';

/// What the withdraw screen needs to start: what the agency can ask for and the methods the admin set.
typedef WithdrawStart = ({WithdrawOverview overview, List<WithdrawMethod> methods});

/// The withdrawal of a charging agency (owner 2026-11-18, inside the agency, not through the withdrawal add-on): the coins that can be asked for, a method with its
/// own commission and limits, the coins to take out, the details the method asks, and the server's quote (dollars, commission, what is received). The quote and
/// every limit are the server's: the app writes what it is told and sends the net the agent confirmed.
class WithdrawScreen extends StatefulWidget {
  const WithdrawScreen({super.key, required this.gateway, this.quoteDelay = const Duration(milliseconds: 400)});

  final AgencyWalletGateway gateway;

  /// How long the typing rests before the quote is asked (a test passes zero).
  final Duration quoteDelay;

  @override
  State<WithdrawScreen> createState() => _WithdrawScreenState();
}

class _WithdrawScreenState extends State<WithdrawScreen> {
  late final Future<WithdrawStart> _start = _load();
  WithdrawStart? _loaded;
  final TextEditingController _coins = TextEditingController();
  final Map<int, TextEditingController> _fields = {};
  WithdrawMethod? _method;
  WithdrawQuote? _quote;
  String? _quoteError;
  bool _quoting = false;
  bool _sending = false;
  final AttemptKey _key = AttemptKey();
  bool _fieldsMissing = false;
  Timer? _timer;
  int _ask = 0;

  static final RegExp _whole = RegExp(r'^[1-9][0-9]{0,15}$');

  Future<WithdrawStart> _load() async {
    final results = await Future.wait<Object>([widget.gateway.withdrawOverview(), widget.gateway.withdrawMethods()]);
    final start = (overview: results[0] as WithdrawOverview, methods: results[1] as List<WithdrawMethod>);
    _loaded = start;
    return start;
  }

  @override
  void dispose() {
    _timer?.cancel();
    _coins.dispose();
    for (final c in _fields.values) {
      c.dispose();
    }
    super.dispose();
  }

  void _pickMethod(WithdrawMethod m) {
    setState(() {
      _method = m;
      _quote = null;
      _quoteError = null;
      _fieldsMissing = false;
      for (final f in m.fields) {
        _fields.putIfAbsent(f.id, TextEditingController.new);
      }
    });
    _scheduleQuote();
  }

  void _scheduleQuote() {
    _timer?.cancel();
    setState(() {
      _quote = null;
      _quoteError = null;
    });
    final method = _method;
    final text = _coins.text.trim();
    if (method == null || !_whole.hasMatch(text)) return;
    // more than the agency has is said on the screen, not asked of the server
    final loaded = _loaded;
    if (loaded != null && _exceeds(text, loaded.overview.available)) return;
    _timer = Timer(widget.quoteDelay, () => _askQuote(method, text));
  }

  Future<void> _askQuote(WithdrawMethod method, String coins) async {
    final mine = ++_ask;
    setState(() => _quoting = true);
    try {
      final quote = await widget.gateway.quote(coins: coins, methodId: method.id);
      if (!mounted || mine != _ask) return;
      setState(() {
        _quote = quote;
        _quoting = false;
      });
    } catch (e) {
      if (!mounted || mine != _ask) return;
      setState(() {
        _quoteError = failureText(e, AgencyWalletStrings.quoteFailed);
        _quoting = false;
      });
    }
  }

  Future<void> _send() async {
    final method = _method;
    final quote = _quote;
    if (method == null || quote == null || _sending) return;
    final typed = <int, String>{for (final f in method.fields) f.id: (_fields[f.id]?.text ?? '').trim()};
    if (method.fields.any((f) => f.required && typed[f.id]!.isEmpty)) {
      setState(() => _fieldsMissing = true);
      return;
    }
    setState(() => _sending = true);
    try {
      final request = await widget.gateway.sendWithdraw(coins: quote.coins, methodId: method.id, fields: {for (final e in typed.entries) if (e.value.isNotEmpty) e.key: e.value}, expectedNet: quote.net, idempotencyKey: _key.of('${method.id}|${quote.coins}|${quote.net}|${typed.entries.map((e) => '${e.key}=${e.value}').join(',')}'));
      _key.settled();
      if (!mounted) return;
      Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => WithdrawStatusScreen(request: request)));
    } catch (e) {
      _key.settled(e);
      if (!mounted) return;
      setState(() => _sending = false);
      AppToast.error(context, failureText(e, AgencyWalletStrings.sendFailed));
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.withdrawTitle.tr(),
      actions: [
        AppIconButton(
          icon: Icons.history_rounded,
          semanticLabel: AgencyWalletStrings.myWithdrawals.tr(),
          onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => WithdrawRequestsScreen(gateway: widget.gateway))),
        ),
      ],
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: AppButton(
            key: const ValueKey('withdraw_send'),
            label: (_sending ? AgencyWalletStrings.sending : AgencyWalletStrings.requestWithdraw).tr(),
            isLoading: _sending,
            onPressed: _quote != null && !_sending ? _send : null,
          ),
        ),
      ),
      body: FutureBuilder<WithdrawStart>(
        future: _start,
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return Padding(padding: EdgeInsets.all(AppSpace.lg.w), child: const AppSkeleton(height: 96, radius: AppRadius.md));
          }
          if (snap.hasError) return AppErrorView(message: AgencyWalletStrings.loadFailed.tr());
          final start = snap.data!;
          if (start.methods.isEmpty) return AppEmptyState(title: AgencyWalletStrings.noWithdrawMethods.tr());
          return _form(context, start);
        },
      ),
    );
  }

  Widget _form(BuildContext context, WithdrawStart start) {
    final method = _method;
    final over = _coins.text.trim().isNotEmpty && _whole.hasMatch(_coins.text.trim()) && _exceeds(_coins.text.trim(), start.overview.available);
    return ListView(
      padding: EdgeInsets.all(AppSpace.lg.w),
      children: [
        AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(AgencyWalletStrings.availableToWithdraw.tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
              SizedBox(height: AppSpace.xs.h),
              CoinAmount(start.overview.available, size: 30, iconSize: 30, short: true),
              if (start.overview.held != '0') ...[
                SizedBox(height: AppSpace.sm.h),
                Row(children: [
                  Expanded(child: Text(AgencyWalletStrings.heldForRequests.tr(), style: AppText.caption(context, color: AppRole.textSecondary))),
                  Flexible(child: CoinAmount(start.overview.held, size: 14, iconSize: 14, short: true)),
                ]),
              ],
            ],
          ),
        ),
        SizedBox(height: AppSpace.lg.h),
        Text(AgencyWalletStrings.withdrawMethod.tr(), style: AppText.title(context)),
        SizedBox(height: AppSpace.sm.h),
        AppCard(
          padding: EdgeInsets.zero,
          child: Column(
            children: [
              for (final m in start.methods)
                AppRadioRow(
                  key: ValueKey('withdraw_method_${m.id}'),
                  label: m.name,
                  subtitle: [
                    // the limits in coins when the server worked them out (at the coin price), else in dollars
                    if (m.minCoins != null) AgencyWalletStrings.minimumCoins.tr(namedArgs: {'amount': AppNum.full(m.minCoins)}) else AgencyWalletStrings.minimumAmount.tr(namedArgs: {'amount': m.minAmount}),
                    if (m.maxCoins != null) AgencyWalletStrings.maximumCoins.tr(namedArgs: {'amount': AppNum.full(m.maxCoins)}) else if (m.maxAmount != null) AgencyWalletStrings.maximumAmount.tr(namedArgs: {'amount': m.maxAmount!}),
                    AgencyWalletStrings.commission.tr(namedArgs: {'percent': PriceLine.percentLabel(m.feePercent)}),
                  ].join(' · '),
                  selected: method?.id == m.id,
                  onTap: () => _pickMethod(m),
                ),
            ],
          ),
        ),
        if (method != null) ...[
          SizedBox(height: AppSpace.lg.h),
          AppTextField(
            key: const ValueKey('withdraw_coins'),
            controller: _coins,
            label: AgencyWalletStrings.coinsToWithdraw.tr(),
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(16)],
            errorText: over
                ? AgencyWalletStrings.amountExceedsAvailable.tr()
                : (_coins.text.trim().isNotEmpty && !_whole.hasMatch(_coins.text.trim()) ? AgencyWalletStrings.enterWholeCoins.tr() : null),
            onChanged: (_) => _scheduleQuote(),
          ),
          for (final f in method.fields) ...[
            SizedBox(height: AppSpace.md.h),
            AppTextField(
              key: ValueKey('withdraw_field_${f.id}'),
              controller: _fields[f.id],
              label: f.name,
              keyboardType: f.isNumber ? TextInputType.number : TextInputType.text,
              errorText: _fieldsMissing && f.required && (_fields[f.id]?.text.trim().isEmpty ?? true) ? AgencyWalletStrings.fieldRequired.tr() : null,
            ),
          ],
          SizedBox(height: AppSpace.lg.h),
          if (_quoting) const AppSkeleton(height: 96, radius: AppRadius.md),
          if (_quoteError != null) Text(_quoteError!, key: const ValueKey('withdraw_quote_error'), style: AppText.body(context, color: AppRole.dangerText)),
          if (_quote != null) _quoteCard(context, _quote!),
        ],
      ],
    );
  }

  Widget _quoteCard(BuildContext context, WithdrawQuote q) {
    Widget line(String label, String value, {bool strong = false}) => Padding(
          padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
          child: Row(children: [
            Expanded(child: Text(label.tr(), style: AppText.body(context, color: strong ? AppRole.textPrimary : AppRole.textSecondary))),
            Text(moneyText(value), textDirection: TextDirection.ltr, style: TextStyle(fontSize: (strong ? 22 : 15).sp, fontWeight: strong ? FontWeight.w800 : FontWeight.w600, color: AppRole.textPrimary)),
          ]),
        );
    return AppCard(
      key: const ValueKey('withdraw_quote'),
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(children: [
        line(AgencyWalletStrings.quoteAmount, q.usd),
        line(AgencyWalletStrings.quoteFee, q.fee),
        const AppDivider(),
        line(AgencyWalletStrings.quoteNet, q.net, strong: true),
      ]),
    );
  }

  /// [typed] is more than [available] (both whole numbers up to 9e15 written as text: compared as text, never as a double).
  static bool _exceeds(String typed, String available) {
    final a = available.replaceFirst(RegExp(r'^0+(?=\d)'), '');
    return typed.length > a.length || (typed.length == a.length && typed.compareTo(a) > 0);
  }
}

/// The request that was sent: the coins held, what is to be received, and its state.
class WithdrawStatusScreen extends StatelessWidget {
  const WithdrawStatusScreen({super.key, required this.request});

  final WithdrawRequest request;

  @override
  Widget build(BuildContext context) {
    final r = request;
    final steps = <AppTimelineStep>[
      AppTimelineStep(title: AgencyWalletStrings.requestSubmitted.tr(), time: whenText(context, r.createdAt)),
      switch (r.status) {
        RequestStatus.approved => AppTimelineStep(title: AgencyWalletStrings.requestApprovedStep.tr(), time: r.decidedAt == null ? null : whenText(context, r.decidedAt!), tone: AppMiniLabelTone.success),
        RequestStatus.rejected => AppTimelineStep(title: AgencyWalletStrings.requestRejectedStep.tr(), time: r.decidedAt == null ? null : whenText(context, r.decidedAt!), note: r.rejectReason, tone: AppMiniLabelTone.danger),
        RequestStatus.pending => AppTimelineStep(title: AgencyWalletStrings.requestPendingStep.tr(), tone: AppMiniLabelTone.warning, done: false),
      },
    ];
    return AppScaffold(
      title: AgencyWalletStrings.withdrawSent.tr(),
      body: ListView(
        padding: EdgeInsets.all(AppSpace.lg.w),
        children: [
          AppCard(
            padding: EdgeInsets.all(AppSpace.lg.w),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(children: [Expanded(child: CoinAmount(r.coins, size: 22, short: true)), RequestStatusChip(r.status)]),
                SizedBox(height: AppSpace.sm.h),
                Text(r.method, style: AppText.body(context, color: AppRole.textSecondary)),
                SizedBox(height: AppSpace.sm.h),
                Text('${AgencyWalletStrings.youReceive.tr()}  ${moneyText(r.net)}', textDirection: TextDirection.ltr, style: AppText.heading(context)),
                if (r.status == RequestStatus.pending) ...[
                  SizedBox(height: AppSpace.md.h),
                  Text(AgencyWalletStrings.withdrawSentHint.tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
                ],
              ],
            ),
          ),
          SizedBox(height: AppSpace.md.h),
          AppCard(padding: EdgeInsets.all(AppSpace.lg.w), child: AppTimeline(steps: steps)),
        ],
      ),
    );
  }
}

/// Every withdrawal request of the agent, newest first; one opens its state.
class WithdrawRequestsScreen extends StatelessWidget {
  const WithdrawRequestsScreen({super.key, required this.gateway});

  final AgencyWalletGateway gateway;

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.myWithdrawals.tr(),
      body: AsyncBody<List<WithdrawRequest>>(
        load: gateway.withdrawRequests,
        isEmpty: (d) => d.isEmpty,
        emptyTitle: AgencyWalletStrings.noWithdrawals,
        builder: (context, requests, reload) => RefreshIndicator(
          onRefresh: reload,
          child: ListView(
            padding: EdgeInsets.all(AppSpace.lg.w),
            children: [
              AppCard(
                padding: EdgeInsets.zero,
                child: Column(
                  children: [
                    for (final r in requests)
                      AppListRow(
                        key: ValueKey('withdraw_request_${r.id}'),
                        title: AppNum.adaptive(r.coins, floor: true),
                        subtitle: '${r.method} · ${moneyFigure(r.net)}',
                        trailing: RequestStatusChip(r.status),
                        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => WithdrawStatusScreen(request: r))),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
