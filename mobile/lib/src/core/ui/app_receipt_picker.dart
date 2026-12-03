import 'package:general/src/core/index.dart';

/// Why a picked file was refused by [AppReceiptPicker.check].
enum AppReceiptProblem { tooLarge, wrongType }

/// Where an upload of a receipt (a transfer proof) stands.
enum AppReceiptState { empty, uploading, uploaded, error }

/// The place a receipt is attached: a dashed drop area while empty; a file card (thumbnail, name, size, change and remove) once picked; a progress line
/// while it goes up; a red edge and a message when it failed. It holds no state and picks nothing: the screen opens the picker on [onPick], checks the
/// file with [check], and hands back the [state]. The thumbnail is the screen's [preview] widget.
class AppReceiptPicker extends StatelessWidget {
  const AppReceiptPicker({
    super.key,
    required this.state,
    required this.title,
    required this.hint,
    required this.onPick,
    this.onRemove,
    this.fileName,
    this.sizeLabel,
    this.preview,
    this.progress,
    this.errorText,
    this.doneLabel,
    this.removeLabel,
    this.changeLabel,
  });

  final AppReceiptState state;

  /// "Upload the transfer image".
  final String title;

  /// "JPG, PNG or WebP, up to 5 MB".
  final String hint;
  final VoidCallback onPick;
  final VoidCallback? onRemove;
  final String? fileName;
  final String? sizeLabel;
  final Widget? preview;

  /// 0 to 1 while [state] is uploading; null is unknown.
  final double? progress;
  final String? errorText;

  /// "Uploaded", on the file card.
  final String? doneLabel;
  final String? removeLabel;
  final String? changeLabel;

  /// 5 MB.
  static const int defaultMaxBytes = 5 * 1024 * 1024;
  static const Set<String> defaultTypes = {'jpg', 'jpeg', 'png', 'webp'};

  /// Whether a file of [bytes] named [name] may be sent: null when it may.
  static AppReceiptProblem? check({required int bytes, required String name, int maxBytes = defaultMaxBytes, Set<String> types = defaultTypes}) {
    final dot = name.lastIndexOf('.');
    final ext = dot < 0 ? '' : name.substring(dot + 1).toLowerCase();
    if (!types.contains(ext)) return AppReceiptProblem.wrongType;
    if (bytes > maxBytes) return AppReceiptProblem.tooLarge;
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final bool failed = state == AppReceiptState.error;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (state == AppReceiptState.empty || failed) _drop(context, failed) else _file(context),
        if (failed && errorText != null) ...[
          AppSpace.sm.hBox,
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.error_outline_rounded, size: AppSize.iconSm.w, color: AppRole.dangerText),
              AppSpace.xs.wBox,
              Expanded(child: Text(AppBidi.forContext(context, errorText!), key: const ValueKey('app_receipt_error'), style: AppText.preview(context, color: AppRole.dangerText))),
            ],
          ),
        ],
      ],
    );
  }

  Widget _drop(BuildContext context, bool failed) {
    return Semantics(
      button: true,
      label: title,
      child: GestureDetector(
        key: const ValueKey('app_receipt_drop'),
        behavior: HitTestBehavior.opaque,
        onTap: onPick,
        child: LayoutBuilder(
          builder: (context, box) => AppDashedBox(
            width: box.maxWidth,
            height: 104.h,
            radius: AppRadius.md,
            strokeWidth: 1.5,
            color: failed ? AppRole.danger : AppRole.borderStrong,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(Icons.upload_file_rounded, size: 28.w, color: failed ? AppRole.dangerText : AppRole.actionInk),
                AppSpace.xs.hBox,
                Text(AppBidi.forContext(context, title), textAlign: TextAlign.center, style: context.bodyMedium.size(14).w700.colorExt(AppRole.textPrimary)),
                Text(AppBidi.forContext(context, hint), textAlign: TextAlign.center, style: AppText.caption(context)),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _file(BuildContext context) {
    final bool up = state == AppReceiptState.uploading;
    return AppCard(
      padding: EdgeInsets.all(AppSpace.md.r),
      child: Column(
        children: [
          Row(
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(AppRadius.sm.r),
                child: SizedBox(width: 56.w, height: 72.h, child: ColoredBox(color: AppRole.surfaceSunken, child: preview ?? const SizedBox.shrink())),
              ),
              AppSpace.md.wBox,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(fileName ?? '', textDirection: TextDirection.ltr, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(14).w700.colorExt(AppRole.textPrimary)),
                    if (sizeLabel != null) Text(sizeLabel!, textDirection: TextDirection.ltr, style: AppText.caption(context)),
                    if (!up && doneLabel != null) ...[
                      AppSpace.xs.hBox,
                      Row(
                        children: [
                          Icon(Icons.check_circle_rounded, size: AppSize.iconSm.w, color: AppRole.accentEdge),
                          AppSpace.xs.wBox,
                          Flexible(child: Text(doneLabel!, style: AppText.caption(context, color: AppRole.accentText).w600)),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
              if (!up && onRemove != null)
                Semantics(
                  button: true,
                  label: removeLabel,
                  child: InkResponse(
                    key: const ValueKey('app_receipt_remove'),
                    onTap: onRemove,
                    radius: 24.r,
                    child: SizedBox(width: 44, height: 44, child: Icon(Icons.close_rounded, size: AppSize.icon.w, color: AppRole.textSecondary)),
                  ),
                ),
            ],
          ),
          if (up) ...[
            AppSpace.md.hBox,
            AppProgress.linear(value: progress ?? 0, height: 6),
          ],
        ],
      ),
    );
  }
}
