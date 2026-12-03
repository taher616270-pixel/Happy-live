import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/attempt_key.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_format.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_widgets.dart';

/// One detail of the transfer (an account number, a name): the label above, the text on ONE line (it scales down, it never breaks), a copy button at the end.
class _CopyRow extends StatelessWidget {
  const _CopyRow({required this.label, required this.value, required this.onCopied});

  final String label;
  final String value;
  final VoidCallback onCopied;

  @override
  Widget build(BuildContext context) {
    final bool latin = !AppBidi.hasArabic(value);
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (label.isNotEmpty) Text(label, style: AppText.caption(context, color: AppRole.textSecondary)),
              SizedBox(height: AppSpace.xs.h),
              FittedBox(
                fit: BoxFit.scaleDown,
                alignment: AlignmentDirectional.centerStart,
                child: Text(value, maxLines: 1, textDirection: latin ? TextDirection.ltr : null, style: AppText.title(context)),
              ),
            ],
          ),
        ),
        AppIconButton(
          icon: Icons.copy_rounded,
          semanticLabel: AgencyWalletStrings.copy.tr(),
          onPressed: () async {
            await Clipboard.setData(ClipboardData(text: value));
            onCopied();
          },
        ),
      ],
    );
  }
}

/// A receipt picture the agent picked: its bytes, its name and its type (the picker's answer, so a test hands the screen a fake one).
class PickedReceipt {
  const PickedReceipt({required this.bytes, required this.name, required this.mime});

  final List<int> bytes;
  final String name;
  final String mime;
}

typedef ReceiptPicker = Future<PickedReceipt?> Function();

/// The square picture of a method in the list, and the space the page keeps under its content for the bar that covers its foot.
const double _methodPicture = 52;
const double _barFoot = 140;

/// The gallery of the phone, one picture.
Future<PickedReceipt?> pickReceiptFromGallery() async {
  final file = await ImagePicker().pickImage(source: ImageSource.gallery);
  if (file == null) return null;
  final name = file.name;
  final ext = name.contains('.') ? name.split('.').last.toLowerCase() : '';
  return PickedReceipt(bytes: await file.readAsBytes(), name: name, mime: ext == 'png' ? 'image/png' : (ext == 'webp' ? 'image/webp' : 'image/jpeg'));
}

/// The first step of the top-up: the transfer methods the admin opened (a bank with its details). A method opens its packages.
class TopupMethodsScreen extends StatelessWidget {
  const TopupMethodsScreen({super.key, required this.gateway, required this.uploader, this.pickReceipt = pickReceiptFromGallery});

  final AgencyWalletGateway gateway;
  final ReceiptUploader uploader;
  final ReceiptPicker pickReceipt;

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.topupTitle.tr(),
      actions: [
        AppIconButton(
          icon: Icons.history_rounded,
          semanticLabel: AgencyWalletStrings.myRequests.tr(),
          onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => TopupRequestsScreen(gateway: gateway, uploader: uploader, pickReceipt: pickReceipt))),
        ),
      ],
      body: AsyncBody<List<TopupMethod>>(
        load: gateway.topupMethods,
        isEmpty: (d) => d.isEmpty,
        emptyTitle: AgencyWalletStrings.noMethods,
        builder: (context, methods, reload) => ListView(
          padding: EdgeInsets.all(AppSpace.lg.w),
          children: [
            Text(AgencyWalletStrings.chooseMethod.tr(), style: AppText.title(context)),
            SizedBox(height: AppSpace.xs.h),
            Text(AgencyWalletStrings.methodHint.tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
            SizedBox(height: AppSpace.lg.h),
            for (final m in methods) ...[
              // a row of its own (not a list row): the picture of the method is a true square whatever the slot a list row gives its leading part
              AppCard(
                key: ValueKey('topup_method_${m.id}'),
                padding: EdgeInsets.all(AppSpace.md.w),
                onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => TopupProductsScreen(gateway: gateway, uploader: uploader, method: m, pickReceipt: pickReceipt),
                )),
                child: Row(children: [
                  SizedBox.square(dimension: _methodPicture.w, child: EntityImage(image: m.photo, size: _methodPicture.w, name: m.title)),
                  SizedBox(width: AppSpace.md.w),
                  Expanded(child: Text(m.title, style: AppText.title(context), maxLines: 1, overflow: TextOverflow.ellipsis)),
                  Icon(Directionality.of(context) == TextDirection.rtl ? Icons.chevron_left_rounded : Icons.chevron_right_rounded, color: AppRole.textSecondary),
                ]),
              ),
              SizedBox(height: AppSpace.sm.h),
            ],
          ],
        ),
      ),
    );
  }
}

/// The packages of a method: the coins, the price, the admin's discount and the price after it. A package opens the transfer.
class TopupProductsScreen extends StatelessWidget {
  const TopupProductsScreen({super.key, required this.gateway, required this.uploader, required this.method, this.pickReceipt = pickReceiptFromGallery});

  final AgencyWalletGateway gateway;
  final ReceiptUploader uploader;
  final TopupMethod method;
  final ReceiptPicker pickReceipt;

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.chooseProduct.tr(),
      body: AsyncBody<List<TopupProduct>>(
        load: () => gateway.topupProducts(method.id),
        isEmpty: (d) => d.isEmpty,
        emptyTitle: AgencyWalletStrings.noProducts,
        skeletonHeight: 84,
        builder: (context, products, reload) => ListView(
          padding: EdgeInsets.all(AppSpace.lg.w),
          children: [
            AppCard(
              padding: EdgeInsets.all(AppSpace.md.w),
              child: Row(children: [
                EntityImage(image: method.photo, size: 44.w, name: method.title),
                SizedBox(width: AppSpace.md.w),
                Expanded(child: Text(method.title, style: AppText.title(context), maxLines: 1, overflow: TextOverflow.ellipsis)),
              ]),
            ),
            SizedBox(height: AppSpace.md.h),
            for (final p in products) ...[
              AppCard(
                key: ValueKey('topup_product_${p.id}'),
                padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
                onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => TopupConfirmScreen(gateway: gateway, uploader: uploader, method: method, product: p, pickReceipt: pickReceipt),
                )),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    CoinAmount(p.coins),
                    SizedBox(height: AppSpace.sm.h),
                    Align(alignment: AlignmentDirectional.centerEnd, child: PriceLine(usd: p.usd, usdDue: p.usdDue, discountPercent: p.discountPercent)),
                  ],
                ),
              ),
              SizedBox(height: AppSpace.md.h),
            ],
          ],
        ),
      ),
    );
  }
}

/// The transfer: what the agent gets and what he pays, the details of the method (plain text, copyable), the receipt (required) and the button that sends the
/// request. The request is sent only with a receipt that went up; the price is the server's text.
class TopupConfirmScreen extends StatefulWidget {
  const TopupConfirmScreen({super.key, required this.gateway, required this.uploader, required this.method, required this.product, this.pickReceipt = pickReceiptFromGallery});

  final AgencyWalletGateway gateway;
  final ReceiptUploader uploader;
  final TopupMethod method;
  final TopupProduct product;
  final ReceiptPicker pickReceipt;

  @override
  State<TopupConfirmScreen> createState() => _TopupConfirmScreenState();
}

class _TopupConfirmScreenState extends State<TopupConfirmScreen> {
  AppReceiptState _receipt = AppReceiptState.empty;
  PickedReceipt? _picked;
  String? _object;
  String? _error;
  double _progress = 0;
  bool _sending = false;
  final AttemptKey _key = AttemptKey();

  Future<void> _pick() async {
    final picked = await widget.pickReceipt();
    if (picked == null || !mounted) return;
    final problem = AppReceiptPicker.check(bytes: picked.bytes.length, name: picked.name);
    if (problem != null) {
      setState(() {
        _picked = picked;
        _object = null;
        _receipt = AppReceiptState.error;
        _error = (problem == AppReceiptProblem.tooLarge ? AgencyWalletStrings.receiptTooLarge : AgencyWalletStrings.receiptWrongType).tr();
      });
      return;
    }
    setState(() {
      _picked = picked;
      _object = null;
      _receipt = AppReceiptState.uploading;
      _progress = 0;
      _error = null;
    });
    try {
      final name = await widget.uploader.upload(
        bytes: picked.bytes,
        fileName: picked.name,
        mime: picked.mime,
        onProgress: (p) {
          if (mounted) setState(() => _progress = p);
        },
      );
      if (!mounted) return;
      setState(() {
        _object = name;
        _receipt = AppReceiptState.uploaded;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _receipt = AppReceiptState.error;
        _error = AgencyWalletStrings.receiptUploadFailed.tr();
      });
    }
  }

  void _remove() => setState(() {
        _picked = null;
        _object = null;
        _receipt = AppReceiptState.empty;
        _error = null;
      });

  Future<void> _send() async {
    final object = _object;
    if (object == null || _sending) return;
    setState(() => _sending = true);
    try {
      final request = await widget.gateway.sendTopup(coinId: widget.product.id, receipt: object, idempotencyKey: _key.of('${widget.product.id}|$object'));
      _key.settled();
      if (!mounted) return;
      Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => TopupStatusScreen(request: request, gateway: widget.gateway, uploader: widget.uploader, pickReceipt: widget.pickReceipt)));
    } catch (e) {
      _key.settled(e);
      if (!mounted) return;
      setState(() => _sending = false);
      AppToast.error(context, AgencyWalletStrings.sendFailed.tr());
    }
  }

  /// A line `label: value` is a row with its own copy button; a text with no such line is one block with one copy button.
  List<(String, String)> _detailRows(String details) {
    final rows = <(String, String)>[];
    for (final line in details.split('\n')) {
      final t = line.trim();
      if (t.isEmpty) continue;
      final i = t.indexOf(':');
      if (i > 0 && i < t.length - 1) {
        rows.add((t.substring(0, i).trim(), t.substring(i + 1).trim()));
      } else {
        rows.add(('', t));
      }
    }
    if (rows.isNotEmpty && rows.every((r) => r.$1.isEmpty)) return [('', details.trim())];
    return rows;
  }

  @override
  Widget build(BuildContext context) {
    final p = widget.product;
    final rows = _detailRows(widget.method.details);
    return AppScaffold(
      title: AgencyWalletStrings.confirmTransfer.tr(),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              AppButton(
                key: const ValueKey('topup_send'),
                label: (_sending ? AgencyWalletStrings.sending : AgencyWalletStrings.transferDone).tr(),
                isLoading: _sending,
                onPressed: _receipt == AppReceiptState.uploaded && !_sending ? _send : null,
              ),
              if (_receipt != AppReceiptState.uploaded) ...[
                SizedBox(height: AppSpace.sm.h),
                Text(AgencyWalletStrings.attachToEnable.tr(), key: const ValueKey('topup_attach_hint'), textAlign: TextAlign.center, style: AppText.caption(context, color: AppRole.textSecondary)),
              ],
            ],
          ),
        ),
      ),
      body: ListView(
        // the bar covers the foot of the page: the receipt area ends above it
        padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.lg.w, AppSpace.lg.w, _barFoot.h),
        children: [
          AppCard(
            padding: EdgeInsets.all(AppSpace.lg.w),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(AgencyWalletStrings.youWillGet.tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
                SizedBox(height: AppSpace.xs.h),
                CoinAmount(p.coins, size: 22),
                Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.md.h), child: const AppDivider()),
                Text(AgencyWalletStrings.amountToTransfer.tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
                SizedBox(height: AppSpace.xs.h),
                Row(children: [
                  Expanded(
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(moneyText(p.usdDue), key: const ValueKey('topup_amount'), maxLines: 1, textDirection: TextDirection.ltr, style: context.bodyMedium.size(34).w800.colorExt(AppRole.textPrimary)),
                    ),
                  ),
                  AppIconButton(
                    key: const ValueKey('topup_amount_copy'),
                    icon: Icons.copy_rounded,
                    semanticLabel: AgencyWalletStrings.copy.tr(),
                    onPressed: () async {
                      await Clipboard.setData(ClipboardData(text: moneyDigits(p.usdDue).replaceAll(',', '')));
                      if (context.mounted) AppToast.info(context, AgencyWalletStrings.copied.tr());
                    },
                  ),
                ]),
                SizedBox(height: AppSpace.sm.h),
                PriceLine(usd: p.usd, usdDue: p.usdDue, discountPercent: p.discountPercent, size: 14),
              ],
            ),
          ),
          SizedBox(height: AppSpace.md.h),
          AppCard(
            padding: EdgeInsets.all(AppSpace.lg.w),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(children: [
                  EntityImage(image: widget.method.photo, size: 44.w, name: widget.method.title),
                  SizedBox(width: AppSpace.md.w),
                  Expanded(child: Text(widget.method.title, style: AppText.title(context), maxLines: 1, overflow: TextOverflow.ellipsis)),
                ]),
                SizedBox(height: AppSpace.sm.h),
                Text(AgencyWalletStrings.transferExactly.tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
                for (final r in rows) ...[
                  SizedBox(height: AppSpace.md.h),
                  _CopyRow(
                    label: r.$1.isEmpty ? AgencyWalletStrings.transferDetails.tr() : r.$1,
                    value: r.$2,
                    onCopied: () => AppToast.info(context, AgencyWalletStrings.copied.tr()),
                  ),
                ],
              ],
            ),
          ),
          SizedBox(height: AppSpace.md.h),
          Text('${AgencyWalletStrings.receiptTitle.tr()} *', style: AppText.title(context)),
          SizedBox(height: AppSpace.sm.h),
          AppReceiptPicker(
            key: const ValueKey('topup_receipt'),
            state: _receipt,
            title: AgencyWalletStrings.uploadReceipt.tr(),
            hint: AgencyWalletStrings.receiptHint.tr(),
            onPick: _pick,
            onRemove: _remove,
            fileName: _picked?.name,
            sizeLabel: _picked == null ? null : '${(_picked!.bytes.length / 1024).round()} KB',
            progress: _receipt == AppReceiptState.uploading ? _progress : null,
            errorText: _error,
            doneLabel: AgencyWalletStrings.receiptUploaded.tr(),
            removeLabel: AgencyWalletStrings.receiptRemove.tr(),
            changeLabel: AgencyWalletStrings.receiptChange.tr(),
          ),
        ],
      ),
    );
  }
}

/// Where a request stands: the disc of its state, what it says, the reason when it was refused, the details of the request (with the receipt), and the way on.
class TopupStatusScreen extends StatelessWidget {
  const TopupStatusScreen({super.key, required this.request, required this.gateway, required this.uploader, this.pickReceipt = pickReceiptFromGallery});

  final TopupRequest request;
  final AgencyWalletGateway gateway;
  final ReceiptUploader uploader;
  final ReceiptPicker pickReceipt;

  @override
  Widget build(BuildContext context) {
    final r = request;
    final (IconData icon, String title, AppMiniLabelTone tone) = switch (r.status) {
      RequestStatus.approved => (Icons.check_rounded, AgencyWalletStrings.requestApprovedTitle, AppMiniLabelTone.success),
      RequestStatus.rejected => (Icons.close_rounded, AgencyWalletStrings.requestRejectedTitle, AppMiniLabelTone.danger),
      RequestStatus.pending => (Icons.hourglass_top_rounded, AgencyWalletStrings.requestPendingTitle, AppMiniLabelTone.warning),
    };
    final (Color fill, Color ink) = AppMiniLabel(label: '', tone: tone).colors;
    final steps = <AppTimelineStep>[
      AppTimelineStep(title: AgencyWalletStrings.requestSubmitted.tr(), time: whenText(context, r.createdAt)),
      switch (r.status) {
        RequestStatus.approved => AppTimelineStep(title: AgencyWalletStrings.requestApprovedStep.tr(), time: r.decidedAt == null ? null : whenText(context, r.decidedAt!), tone: AppMiniLabelTone.success),
        RequestStatus.rejected => AppTimelineStep(title: AgencyWalletStrings.requestRejectedStep.tr(), time: r.decidedAt == null ? null : whenText(context, r.decidedAt!), tone: AppMiniLabelTone.danger),
        RequestStatus.pending => AppTimelineStep(title: AgencyWalletStrings.requestPendingStep.tr(), tone: AppMiniLabelTone.warning, done: false),
      },
    ];
    Widget detail(String label, Widget value) => Padding(
          padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
          child: Row(children: [
            Expanded(child: Text(label.tr(), style: AppText.caption(context, color: AppRole.textSecondary))),
            Flexible(child: value),
          ]),
        );
    return AppScaffold(
      title: AgencyWalletStrings.requestStatusTitle.tr(),
      body: ListView(
        padding: EdgeInsets.all(AppSpace.lg.w),
        children: [
          Center(child: AppQuietDisc.child(Icon(icon, size: 46.w, color: ink), diameter: 96)),
          SizedBox(height: AppSpace.md.h),
          Text(title.tr(), textAlign: TextAlign.center, style: AppText.heading(context, color: ink)),
          if (r.status == RequestStatus.pending) ...[
            SizedBox(height: AppSpace.xs.h),
            Text(AgencyWalletStrings.requestSentHint.tr(), textAlign: TextAlign.center, style: AppText.caption(context, color: AppRole.textSecondary)),
          ],
          if (r.status == RequestStatus.rejected && (r.rejectReason ?? '').isNotEmpty) ...[
            SizedBox(height: AppSpace.lg.h),
            Container(
              key: const ValueKey('topup_reject_reason'),
              padding: EdgeInsets.all(AppSpace.md.w),
              decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(AppRadius.md.r)),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(AgencyWalletStrings.rejectionReason.tr(), style: AppText.caption(context, color: ink)),
                SizedBox(height: AppSpace.xs.h),
                Text(r.rejectReason!, style: AppText.body(context, color: ink)),
              ]),
            ),
          ],
          SizedBox(height: AppSpace.lg.h),
          AppCard(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
            child: Column(children: [
              Align(alignment: AlignmentDirectional.centerStart, child: Padding(padding: EdgeInsets.only(top: AppSpace.sm.h), child: CoinAmount(r.coins, size: 22, short: true))),
              const AppDivider(),
              detail(AgencyWalletStrings.requestNumber, Text('#${r.id}', textDirection: TextDirection.ltr, style: AppText.body(context))),
              if (r.method.isNotEmpty) detail(AgencyWalletStrings.requestMethod, Text(r.method, style: AppText.body(context), maxLines: 1, overflow: TextOverflow.ellipsis)),
              detail(AgencyWalletStrings.requestDate, Text(whenText(context, r.createdAt), style: AppText.body(context))),
              detail(AgencyWalletStrings.amountToTransfer, PriceLine(usd: r.usd, usdDue: r.usdDue, discountPercent: r.discountPercent, size: 16)),
              if (r.receiptUrl.isNotEmpty) ...[
                const AppDivider(),
                AppListRow(
                  key: const ValueKey('topup_view_receipt'),
                  icon: Icons.receipt_long_outlined,
                  title: AgencyWalletStrings.viewReceipt.tr(),
                  onTap: () => AppImageViewer.show(context, url: r.receiptUrl),
                ),
              ],
            ]),
          ),
          SizedBox(height: AppSpace.md.h),
          AppCard(padding: EdgeInsets.all(AppSpace.lg.w), child: AppTimeline(steps: steps)),
          SizedBox(height: AppSpace.lg.h),
          AppButton(
            key: const ValueKey('topup_new_request'),
            label: AgencyWalletStrings.newRequest.tr(),
            onPressed: () => Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => TopupMethodsScreen(gateway: gateway, uploader: uploader, pickReceipt: pickReceipt))),
          ),
          SizedBox(height: AppSpace.sm.h),
          AppButton(
            key: const ValueKey('topup_my_requests'),
            label: AgencyWalletStrings.myRequests.tr(),
            variant: AppButtonVariant.secondary,
            onPressed: () => Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => TopupRequestsScreen(gateway: gateway, uploader: uploader, pickReceipt: pickReceipt))),
          ),
        ],
      ),
    );
  }
}

/// Every top-up request of the agent, newest first; one opens its status.
class TopupRequestsScreen extends StatelessWidget {
  const TopupRequestsScreen({super.key, required this.gateway, required this.uploader, this.pickReceipt = pickReceiptFromGallery});

  final AgencyWalletGateway gateway;
  final ReceiptUploader uploader;
  final ReceiptPicker pickReceipt;

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyWalletStrings.myRequests.tr(),
      body: AsyncBody<List<TopupRequest>>(
        load: gateway.topupRequests,
        isEmpty: (d) => d.isEmpty,
        emptyTitle: AgencyWalletStrings.noRequests,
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
                        key: ValueKey('topup_request_${r.id}'),
                        title: AppNum.adaptive(r.coins, floor: true),
                        subtitle: [moneyFigure(r.usdDue), whenText(context, r.createdAt), if (r.method.isNotEmpty) r.method].join(' · '),
                        trailing: RequestStatusChip(r.status),
                        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => TopupStatusScreen(request: r, gateway: gateway, uploader: uploader, pickReceipt: pickReceipt))),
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
