import 'package:general/src/core/index.dart';

/// Where the look-up of the person typed into an [AppRecipientSheet] stands.
enum AppRecipientLookup { idle, searching, found, notFound }

/// The body of a sheet that offers an item two ways: use it now, or send it to someone by their ID. Put it inside [AppBottomSheet].
///  - the header: the item's [thumb], its [title] and a [chip] (how long it lasts);
///  - [primaryLabel] (use now) with a small [primaryHint] under it;
///  - a divider with [dividerLabel] ("or send it as a gift");
///  - the recipient's ID field ([fieldLabel], [controller]), and under it by [lookup]: nothing, a spinner, the person found ([recipientName], [recipientId],
///    [recipientImage], marked as chosen) or [notFoundText] in the danger colour on the field;
///  - [sendLabel]: off until a person is found, quietly outlined once one is.
/// It holds no state and asks nobody: the screen runs the look-up and feeds [lookup].
class AppRecipientSheet extends StatelessWidget {
  const AppRecipientSheet({
    super.key,
    required this.thumb,
    required this.title,
    required this.controller,
    required this.lookup,
    required this.primaryLabel,
    required this.sendLabel,
    required this.fieldLabel,
    this.chip,
    this.primaryHint,
    this.dividerLabel,
    this.onPrimary,
    this.onChanged,
    this.onSend,
    this.recipientName,
    this.recipientId,
    this.recipientImage = '',
    this.notFoundText,
    this.sending = false,
    this.sendLeading,
  });

  final Widget thumb;
  final String title;
  final String? chip;
  final String primaryLabel;
  final String? primaryHint;
  final String? dividerLabel;
  final VoidCallback? onPrimary;
  final String fieldLabel;
  final TextEditingController controller;
  final ValueChanged<String>? onChanged;
  final AppRecipientLookup lookup;
  final String? recipientName;
  final Widget? recipientId;
  final String recipientImage;
  final String? notFoundText;
  final String sendLabel;
  final VoidCallback? onSend;
  final bool sending;

  /// A 20 dp icon before the [sendLabel] (the gift mark).
  final Widget? sendLeading;

  @override
  Widget build(BuildContext context) {
    final bool found = lookup == AppRecipientLookup.found;
    return Padding(
      padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.sm.h, AppSpace.lg.w, AppSpace.lg.h),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(children: [
            ClipRRect(borderRadius: BorderRadius.circular(AppRadius.md.r), child: SizedBox(width: 63.r, height: 63.r, child: thumb)),
            SizedBox(width: AppSpace.md.w),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyLarge.size(22).w800.colorExt(AppRole.textPrimary)),
                if (chip != null) ...[
                  SizedBox(height: AppSpace.xs.h),
                  AppMiniLabel(label: chip!, tone: AppMiniLabelTone.neutral),
                ],
              ]),
            ),
          ]),
          SizedBox(height: AppSpace.lg.h),
          AppButton(label: primaryLabel, onPressed: sending ? null : onPrimary, size: AppButtonSize.lg),
          if (primaryHint != null) ...[
            SizedBox(height: AppSpace.sm.h),
            Text(primaryHint!, textAlign: TextAlign.center, style: context.bodySmall.size(13).colorExt(AppRole.textSecondary)),
          ],
          if (dividerLabel != null) ...[
            SizedBox(height: AppSpace.lg.h),
            Row(children: [
              Expanded(child: Divider(color: AppRole.border, height: 1)),
              Padding(padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w), child: Text(dividerLabel!, style: context.bodySmall.size(13).colorExt(AppRole.textSecondary))),
              Expanded(child: Divider(color: AppRole.border, height: 1)),
            ]),
          ],
          SizedBox(height: AppSpace.md.h),
          AppTextField(
            controller: controller,
            label: fieldLabel,
            // a special ID may carry letters: plain text keyboard, no suggestions, no digit filter
            keyboardType: TextInputType.visiblePassword,
            autocorrect: false,
            enableSuggestions: false,
            textInputAction: TextInputAction.search,
            prefix: Icon(Icons.search_rounded, size: AppSize.iconSm.r),
            suffix: lookup == AppRecipientLookup.searching ? SizedBox(width: 18.r, height: 18.r, child: CircularProgressIndicator(strokeWidth: 2, color: AppRole.accentText)) : null,
            errorText: lookup == AppRecipientLookup.notFound ? notFoundText : null,
            onChanged: onChanged,
          ),
          if (found) ...[
            SizedBox(height: AppSpace.md.h),
            DecoratedBox(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(AppRadius.md.r),
                border: Border.all(color: AppRole.accentEdge, width: 1.5),
              ),
              child: AppUserRow(
                name: recipientName ?? '',
                image: recipientImage,
                id: recipientId,
                trailing: Icon(Icons.check_rounded, color: AppRole.accentText),
              ),
            ),
          ],
          SizedBox(height: AppSpace.md.h),
          if (found)
            AppButton.styled(
              title: sendLeading == null
                  ? sendLabel
                  : Row(mainAxisSize: MainAxisSize.min, children: [
                      IconTheme(data: IconThemeData(color: AppRole.actionInk, size: 20.r), child: sendLeading!),
                      SizedBox(width: AppSpace.sm.w),
                      TextWidget(sendLabel, style: context.bodyMedium.copyWith(fontSize: 16.sp, fontWeight: FontWeight.w600).colorExt(AppRole.actionInk)),
                    ]),
              onPressed: sending ? null : onSend,
              backgroundColor: AppRole.surface,
              borderColor: AppRole.accentEdge,
              borderWidth: 1.5,
              titleColor: AppRole.actionInk,
              height: 52,
              radius: AppRadius.md,
              isLoading: sending,
              cLoadingColor: AppRole.actionInk,
            )
          else
            AppButton(label: sendLabel, onPressed: null, size: AppButtonSize.lg, leading: sendLeading),
        ],
      ),
    );
  }
}
