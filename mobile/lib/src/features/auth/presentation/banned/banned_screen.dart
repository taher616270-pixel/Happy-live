import 'dart:async';

import 'package:intl/intl.dart' as intl;

import 'package:general/src/core/index.dart';

/// Shown for any request that answers "this account/device is banned" (see
/// [BanNotice]). Opened from the Dio interceptor, never by a page.
///
/// Every detail is optional: no reason row without a reason, no support button
/// without a support value (some servers send none, so only the plain text shows).
class BannedScreen extends StatefulWidget {
  const BannedScreen({
    super.key,
    required this.notice,
    this.onContactSupport,
    this.onRefresh,
    this.onLogOut,
    this.now = DateTime.now,
    this.userId,
  });

  final BanNotice notice;

  /// Test seam; defaults to opening the phone, WhatsApp or mail link externally.
  final void Function(Uri uri)? onContactSupport;

  /// Test seam; defaults to [_refresh].
  final VoidCallback? onRefresh;

  /// Test seam; defaults to the local sign-out (the server logout is refused
  /// for a banned account).
  final VoidCallback? onLogOut;

  final DateTime Function() now;

  /// The number the user knows themselves by, for support. Defaults to the
  /// signed-in profile in app state; null when none is loaded (e.g. the ban hit
  /// before the profile ever did).
  final String? userId;

  @override
  State<BannedScreen> createState() => _BannedScreenState();
}

class _BannedScreenState extends State<BannedScreen> {
  Timer? _ticker;
  bool _expiredHandled = false;

  DateTime? get _end =>
      widget.notice.isPermanent ? null : widget.notice.expiresAt;

  @override
  void initState() {
    super.initState();
    if (_end != null) {
      _ticker = Timer.periodic(const Duration(seconds: 20), (_) => _tick());
    }
  }

  @override
  void dispose() {
    _ticker?.cancel();
    super.dispose();
  }

  void _tick() {
    final end = _end;
    if (end == null || !mounted) return;
    if (!widget.now().isBefore(end) && !_expiredHandled) {
      _expiredHandled = true;
      _ticker?.cancel();
      _refresh();
    }
    setState(() {});
  }

  /// A lifted ban must get the user back to normal. The blocs created while the
  /// ban was refusing every call sit in their failure state inside the DI
  /// container, so a plain navigation would show them again; rebuilding the
  /// container is the same reset logout runs.
  Future<void> _refresh() async {
    final onRefresh = widget.onRefresh;
    if (onRefresh != null) return onRefresh();
    final navigator = Navigator.of(context);
    await DependencyInjectionService.reset();
    await DependencyInjectionService.init();
    navigator.pushNamedAndRemoveUntil(Routes.splash, (_) => false);
  }

  String? get _userId {
    if (widget.userId != null) return widget.userId;
    final me = MyDataModel.getInstance();
    final shown = me.shownId;
    return shown.isNotEmpty && shown != '0' ? shown : null;
  }

  @override
  Widget build(BuildContext context) {
    final notice = widget.notice;
    final end = _end;
    final temporary = end != null;
    final reason = notice.reason;
    final support = notice.support;

    return PopScope(
      canPop: false,
      child: Scaffold(
        backgroundColor: ColorManager.scaffoldBg,
        body: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: context.paddingSymmetric(horizontal: 24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.block, size: 96.h, color: AppRole.danger),
                  AppSpace.xl.hBox,
                  TextWidget(
                    (temporary
                            ? StringManager.banTemporaryTitle
                            : StringManager.accountBannedTitle)
                        .tr(),
                    textAlign: TextAlign.center,
                    style: context.bodyLarge.w600.colorExt(ColorManager.fillForInk(AppRole.dangerText, ColorManager.scaffoldBg, minRatio: 6)),
                  ),
                  AppSpace.md.hBox,
                  TextWidget(
                    (temporary
                            ? StringManager.banTemporaryBody
                            : StringManager.accountBannedBody)
                        .tr(),
                    textAlign: TextAlign.center,
                    style: context.bodyMedium
                        .copyWith(color: ColorManager.secondaryText),
                  ),
                  if (temporary) ...[
                    AppSpace.xl.hBox,
                    _Countdown(remaining: end.difference(widget.now())),
                  ],
                  if (reason != null) ...[
                    AppSpace.xl.hBox,
                    TextWidget(
                      StringManager.banReason.tr(),
                      textAlign: TextAlign.center,
                      style: context.bodyMedium.w600
                          .colorExt(ColorManager.textPrimary),
                    ),
                    AppSpace.xs.hBox,
                    TextWidget(
                      reason,
                      textAlign: TextAlign.center,
                      style: context.bodyMedium
                          .copyWith(color: ColorManager.secondaryText),
                    ),
                  ],
                  if (notice.isPermanent || temporary) ...[
                    AppSpace.xl.hBox,
                    TextWidget(
                      notice.isPermanent
                          ? StringManager.banPermanentNotice.tr()
                          : StringManager.banEndsOnNotice.tr(
                              namedArgs: {'date': _date(context, end!)},
                            ),
                      textAlign: TextAlign.center,
                      style: context.bodyMedium.w600
                          .colorExt(ColorManager.textPrimary),
                    ),
                  ],
                  if (_userId != null) ...[
                    AppSpace.md.hBox,
                    PublicIdView(value: _userId!, copyable: false, mainAxisAlignment: MainAxisAlignment.center, textStyle: context.bodyMedium
                          .copyWith(color: ColorManager.secondaryText)),
                  ],
                  AppSpace.xxl.hBox,
                  TextWidget(
                    StringManager.banContactSupport.tr(),
                    textAlign: TextAlign.center,
                    style: context.bodyMedium
                        .copyWith(color: ColorManager.secondaryText),
                  ),
                  if (support != null)
                    SupportContactButtons(
                      support: support,
                      onOpen: widget.onContactSupport,
                    ),
                  AppSpace.xxl.hBox,
                  AppButton(
                    label: StringManager.refresh.tr(),
                    onPressed: _refresh,
                    variant: AppButtonVariant.secondary,
                  ),
                  AppSpace.md.hBox,
                  AppButton(
                    label: StringManager.logOut.tr(),
                    onPressed: widget.onLogOut ?? DioFactory.signOutLocally,
                    variant: AppButtonVariant.ghost,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  String _date(BuildContext context, DateTime date) {
    try {
      return intl.DateFormat.yMMMd(context.locale.toString())
          .add_jm()
          .format(date);
    } catch (_) {
      return intl.DateFormat('yyyy-MM-dd HH:mm').format(date);
    }
  }
}

class _Countdown extends StatelessWidget {
  const _Countdown({required this.remaining});

  final Duration remaining;

  @override
  Widget build(BuildContext context) {
    final left = remaining.isNegative ? Duration.zero : remaining;
    final cells = [
      (left.inDays, StringManager.days),
      (left.inHours % 24, StringManager.banCountdownHours),
      (left.inMinutes % 60, StringManager.banCountdownMinutes),
    ];
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        for (final (value, label) in cells)
          Container(
            width: 84.w,
            margin: context.paddingSymmetric(horizontal: 5),
            padding: context.paddingSymmetric(vertical: 10),
            decoration: BoxDecoration(
              color: AppRole.surface,
              borderRadius: BorderRadius.circular(AppRadius.sm.r),
              border: Border.all(color: AppRole.border, width: 1),
            ),
            child: Column(
              children: [
                TextWidget(
                  value.toString().padLeft(2, '0'),
                  style: context.bodyLarge.w600
                      .colorExt(ColorManager.textPrimary),
                ),
                TextWidget(
                  label.tr(),
                  style: context.bodyMedium
                      .copyWith(color: ColorManager.secondaryText),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
