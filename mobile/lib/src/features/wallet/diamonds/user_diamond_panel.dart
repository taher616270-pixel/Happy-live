import 'package:easy_localization/easy_localization.dart' as ez;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_cubit.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_math.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_models.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_strings.dart';
import 'package:general/src/features/wallet/presentation/coin_icon.dart';
import 'package:general/src/features/wallet/presentation/diamond_icon.dart';

/// The wallet's "Diamonds" tab: the balance and the price, the amount to convert with the coins it gives shown before the user
/// confirms, and the ledger of the conversions. The arithmetic is [UserDiamondMath], the same as the server's.
class UserDiamondPanel extends StatefulWidget {
  const UserDiamondPanel({super.key, this.cubit});

  /// The state holder; the wallet's own by default.
  final UserDiamondCubit? cubit;

  static const amountFieldKey = ValueKey('userDiamondAmount');
  static const allButtonKey = ValueKey('userDiamondAll');
  static const previewKey = ValueKey('userDiamondPreview');
  static const convertButtonKey = ValueKey('userDiamondConvert');
  static const deductKey = ValueKey('userDiamondDeduct');

  @override
  State<UserDiamondPanel> createState() => _UserDiamondPanelState();
}

class _UserDiamondPanelState extends State<UserDiamondPanel> {
  late final UserDiamondCubit _cubit = widget.cubit ?? di<UserDiamondCubit>();
  final _amount = TextEditingController();
  final _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    _amount.addListener(() => setState(() {}));
    _scroll.addListener(() {
      if (_scroll.position.pixels >= _scroll.position.maxScrollExtent - 200) _cubit.loadMore();
    });
    if (_cubit.state.status != UserDiamondStatus.ready) _cubit.load();
  }

  @override
  void dispose() {
    _amount.dispose();
    _scroll.dispose();
    super.dispose();
  }

  static String _fmt(int value) => AppNum.full(value);

  /// "10 diamonds" in the form the language gives the number (its plural rules); a bundle without the plural keys shows the plain word.
  static String diamonds(int amount) => '${_fmt(amount)} ${_unit(amount)}';

  static String _unit(int amount) {
    String text;
    try {
      text = ez.plural(UserDiamondStrings.unit, amount);
    } on Error {
      text = UserDiamondStrings.unit;
    }
    if (!text.startsWith(UserDiamondStrings.unit)) return text;
    final word = UserDiamondStrings.unitWord.tr();
    return word == UserDiamondStrings.unitWord ? 'Diamonds' : word;
  }

  int? get _typed => AppNum.toInt64OrNull(_amount.text);

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<UserDiamondCubit, UserDiamondState>(
      bloc: _cubit,
      builder: (context, state) {
        if (state.status == UserDiamondStatus.loading && state.summary == null) return const _Skeleton();
        if (state.status == UserDiamondStatus.error && state.summary == null) {
          return Center(child: AppErrorView(onRetry: _cubit.load));
        }
        final summary = state.summary!;
        return ListView(
          controller: _scroll,
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.lg.h, AppSpace.lg.w, AppSpace.xxl.h + MediaQuery.of(context).padding.bottom),
          children: [
            _BalanceCard(summary: summary),
            AppSpace.lg.hBox,
            if (summary.rate == null)
              const AppCard(child: AppEmptyState(title: UserDiamondStrings.unavailable))
            else
              _convertCard(context, state, summary),
            AppSpace.lg.hBox,
            _History(state: state),
          ],
        );
      },
    );
  }

  Widget _convertCard(BuildContext context, UserDiamondState state, UserDiamondSummary summary) {
    final rate = summary.rate!;
    final typed = _typed;
    final issue = UserDiamondMath.issue(amount: typed, balance: summary.balance, rate: rate);
    final coins = issue == null ? UserDiamondMath.coinsFor(typed!, rate) : 0;
    final cost = issue == null ? UserDiamondMath.costFor(typed!, rate) : 0;
    final empty = summary.balance < 1;
    final showError = typed != null && typed > 0 && issue != null;
    final error = switch (issue) {
      UserDiamondIssue.overBalance => UserDiamondStrings.notEnough.tr(),
      UserDiamondIssue.belowMinimum => UserDiamondStrings.minimum.tr(namedArgs: {'diamonds': diamonds(rate)}),
      _ => null,
    };
    final canAll = !empty && summary.balance >= rate && !state.converting;

    return AppCard(
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(UserDiamondStrings.convertTitle.tr(), isTranslate: false, style: context.bodyMedium.size(16).w600.colorExt(AppRole.textPrimary)),
          AppSpace.md.hBox,
          AppTextField(
            key: UserDiamondPanel.amountFieldKey,
            controller: _amount,
            label: UserDiamondStrings.amountLabel,
            hint: '0',
            helper: empty ? UserDiamondStrings.noDiamonds.tr() : UserDiamondStrings.minimum.tr(namedArgs: {'diamonds': diamonds(rate)}),
            errorText: showError ? error : null,
            keyboardType: TextInputType.number,
            textInputAction: TextInputAction.done,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            maxLength: 16,
            enabled: !empty,
            readOnly: state.converting,
            prefix: const DiamondIcon(size: 24),
            suffix: AppButton(
              key: UserDiamondPanel.allButtonKey,
              label: UserDiamondStrings.all,
              variant: AppButtonVariant.ghost,
              expand: false,
              onPressed: canAll ? () => _amount.text = '${UserDiamondMath.maxConvertible(summary.balance, rate)}' : null,
            ),
            onSubmitted: (_) {
              if (issue == null) _confirm(context, typed!, coins, cost);
            },
          ),
          AppSpace.md.hBox,
          Container(
            key: UserDiamondPanel.previewKey,
            constraints: BoxConstraints(minHeight: 64.h),
            padding: EdgeInsets.all(AppSpace.md.w),
            decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.md.r)),
            child: Semantics(
              liveRegion: true,
              label: UserDiamondStrings.youWillGetCoins.tr(namedArgs: {'coins': _fmt(coins)}),
              child: ExcludeSemantics(
                child: Row(
                  children: [
                    Expanded(child: TextWidget(UserDiamondStrings.youWillGet.tr(), isTranslate: false, style: context.bodyMedium.size(14).colorExt(AppRole.textSecondary))),
                    Expanded(
                      flex: 2,
                      child: Align(
                        alignment: AlignmentDirectional.centerEnd,
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: TextWidget(_fmt(coins), isTranslate: false, style: context.bodyMedium.size(20).w700.colorExt(issue == null ? AppRole.textPrimary : AppRole.textSecondary)),
                        ),
                      ),
                    ),
                    AppSpace.sm.wBox,
                    CoinIcon(size: 28.w),
                  ],
                ),
              ),
            ),
          ),
          AppSpace.xs.hBox,
          TextWidget(
            issue == null ? UserDiamondStrings.willDeduct.tr(namedArgs: {'diamonds': diamonds(cost)}) : UserDiamondStrings.enterAmount.tr(),
            key: UserDiamondPanel.deductKey,
            isTranslate: false,
            style: context.bodyMedium.size(13).colorExt(AppRole.textSecondary),
          ),
          AppSpace.md.hBox,
          AppButton(
            key: UserDiamondPanel.convertButtonKey,
            label: UserDiamondStrings.convert,
            size: AppButtonSize.lg,
            isLoading: state.converting,
            onPressed: issue == null && !state.converting ? () => _confirm(context, typed!, coins, cost) : null,
          ),
        ],
      ),
    );
  }

  Future<void> _confirm(BuildContext context, int amount, int coins, int cost) async {
    FocusScope.of(context).unfocus();
    final ok = await AppDialog.open<bool>(
      context: context,
      builder: (dialogContext) => AppDialog.animated(
        title: UserDiamondStrings.confirmTitle.tr(),
        conText: UserDiamondStrings.convert.tr(),
        onTap: () => Navigator.of(dialogContext).pop(true),
        onTapCancel: () => Navigator.of(dialogContext).pop(false),
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const DiamondIcon(size: 32),
                  AppSpace.sm.wBox,
                  TextWidget(_fmt(cost), isTranslate: false, style: dialogContext.bodyMedium.size(20).w800.colorExt(AppRole.textPrimary)),
                  AppSpace.md.wBox,
                  Icon(Directionality.of(dialogContext) == TextDirection.rtl ? Icons.arrow_back : Icons.arrow_forward, size: 22, color: AppRole.textSecondary),
                  AppSpace.md.wBox,
                  CoinIcon(size: 32.w),
                  AppSpace.sm.wBox,
                  TextWidget(_fmt(coins), isTranslate: false, style: dialogContext.bodyMedium.size(20).w800.colorExt(AppRole.textPrimary)),
                ],
              ),
              AppSpace.md.hBox,
              TextWidget(
                UserDiamondStrings.confirmBody.tr(namedArgs: {'diamonds': diamonds(cost), 'coins': _fmt(coins)}),
                isTranslate: false,
                textAlign: TextAlign.center,
                style: dialogContext.bodyMedium.size(14).colorExt(AppRole.textSecondary),
              ),
            ],
          ),
        ),
      ),
    );
    if (ok != true || !context.mounted) return;
    final outcome = await _cubit.convert(amount: amount, expectedCoins: coins);
    if (!context.mounted || outcome == null) return;
    final done = outcome.conversion;
    if (done != null) {
      _amount.clear();
      AppToast.success(context, UserDiamondStrings.done.tr(namedArgs: {'diamonds': diamonds(done.taken), 'coins': _fmt(done.coins)}));
    } else if (outcome.refusal!.priceChanged) {
      AppToast.warning(context, UserDiamondStrings.priceChanged.tr());
    } else {
      final message = outcome.refusal!.message;
      AppToast.error(context, message.isEmpty ? UserDiamondStrings.failed.tr() : message);
    }
  }
}

class _BalanceCard extends StatelessWidget {
  const _BalanceCard({required this.summary});

  final UserDiamondSummary summary;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(UserDiamondStrings.balanceTitle.tr(), isTranslate: false, style: context.bodyMedium.size(14).colorExt(AppRole.textSecondary)),
          AppSpace.sm.hBox,
          Row(
            children: [
              DiamondIcon(size: 40.w),
              AppSpace.sm.wBox,
              Expanded(
                child: TweenAnimationBuilder<double>(
                  tween: Tween(end: summary.balance.toDouble()),
                  duration: MediaQuery.of(context).disableAnimations ? Duration.zero : const Duration(milliseconds: 400),
                  builder: (context, value, _) => FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: AlignmentDirectional.centerStart,
                    child: TextWidget(AppNum.adaptive(value.round(), floor: true), isTranslate: false, style: context.bodyMedium.size(32).w800.colorExt(AppRole.textPrimary)),
                  ),
                ),
              ),
            ],
          ),
          if (summary.rate != null) ...[
            AppSpace.xs.hBox,
            TextWidget(
              UserDiamondStrings.rateLine.tr(namedArgs: {'diamonds': _UserDiamondPanelState.diamonds(summary.rate!)}),
              isTranslate: false,
              style: context.bodyMedium.size(13).colorExt(AppRole.textSecondary),
            ),
          ],
        ],
      ),
    );
  }
}

class _History extends StatelessWidget {
  const _History({required this.state});

  final UserDiamondState state;

  @override
  Widget build(BuildContext context) {
    final lines = state.lines.where((l) => l.isExchange).toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        TextWidget(UserDiamondStrings.historyTitle.tr(), isTranslate: false, style: context.bodyMedium.size(14).w600.colorExt(AppRole.textSecondary)),
        AppSpace.sm.hBox,
        AppCard(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
          child: lines.isEmpty
              ? Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.lg.h), child: const AppEmptyState(title: UserDiamondStrings.historyEmpty))
              : Column(
                  children: [
                    for (var i = 0; i < lines.length; i++) ...[
                      if (i > 0) const AppDivider(),
                      _Row(line: lines[i], highlight: lines[i].id == state.highlightId),
                    ],
                    if (state.loadingMore)
                      Padding(padding: EdgeInsets.all(AppSpace.md.w), child: const AppLoading.inline(size: 24)),
                  ],
                ),
        ),
      ],
    );
  }
}

/// Latin digits, year-month-day and 24-hour time, like the rest of the app's records; no locale data needed.
String _stamp(DateTime at) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${at.year}-${two(at.month)}-${two(at.day)} ${two(at.hour)}:${two(at.minute)}';
}

class _Row extends StatelessWidget {
  const _Row({required this.line, required this.highlight});

  final UserDiamondLine line;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    final at = line.createdAt;
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: highlight ? 1 : 0, end: 0),
      duration: highlight && !MediaQuery.of(context).disableAnimations ? const Duration(milliseconds: 1200) : Duration.zero,
      builder: (context, t, child) => Container(color: AppRole.accentSoft.withValues(alpha: AppRole.accentSoft.a * t), child: child),
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: 64.h),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  TextWidget(
                    UserDiamondStrings.historyRow.tr(namedArgs: {'diamonds': _UserDiamondPanelState.diamonds(line.amount.abs())}),
                    isTranslate: false,
                    style: context.bodyMedium.size(15).w600.colorExt(AppRole.textPrimary),
                  ),
                  if (at != null)
                    TextWidget(_stamp(at), isTranslate: false, style: context.bodyMedium.size(13).colorExt(AppRole.textSecondary)),
                ],
              ),
            ),
            TextWidget(UserDiamondStrings.historyCoins.tr(namedArgs: {'coins': _UserDiamondPanelState._fmt(line.coins)}), isTranslate: false, style: context.bodyMedium.size(15).w700.colorExt(AppRole.successText)),
            AppSpace.xs.wBox,
            CoinIcon(size: 16.w),
          ],
        ),
      ),
    );
  }
}

class _Skeleton extends StatelessWidget {
  const _Skeleton();

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.all(AppSpace.lg.w),
      children: [
        Row(children: [AppSkeleton.circle(size: 40.w), AppSpace.sm.wBox, const AppSkeleton(width: 120, height: 32)]),
        AppSpace.lg.hBox,
        const AppSkeleton(height: 56),
        AppSpace.md.hBox,
        const AppSkeleton(height: 64),
        AppSpace.md.hBox,
        const AppSkeleton(height: 56),
        AppSpace.lg.hBox,
        for (var i = 0; i < 3; i++) ...[const AppSkeleton(height: 48), AppSpace.sm.hBox],
      ],
    );
  }
}
