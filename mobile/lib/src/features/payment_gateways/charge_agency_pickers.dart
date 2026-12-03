import 'package:flutter/cupertino.dart';
import 'package:general/src/core/index.dart';

/// The wheel the charge agency screens pick a country or a payment gateway with, inside the kit's bottom sheet
/// (title, handle, safe area), with the kit's cancel / confirm buttons above the wheel.
showCupertinoPicker({
  required BuildContext context,
  required ValueChanged<int> onChanged,
  required List<Widget> children,
  required bool isFirstOpen,
  required void Function() onConfirm,
  required String title,
}) {
  showAppBottomSheet<void>(
    context,
    title: title,
    height: 300.h,
    child: Column(
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            AppButton(
              label: StringManager.cancel.tr(),
              onPressed: () => Navigator.pop(context),
              variant: AppButtonVariant.ghost,
              size: AppButtonSize.sm,
              expand: false,
            ),
            AppButton(
              label: StringManager.confirm.tr(),
              onPressed: () {
                onConfirm();
                Navigator.pop(context);
              },
              variant: AppButtonVariant.ghost,
              size: AppButtonSize.sm,
              expand: false,
            ),
          ],
        ),
        Expanded(
          child: CupertinoTheme(
            data: CupertinoThemeData(
              textTheme: CupertinoTextThemeData(
                dateTimePickerTextStyle: context.titleMedium.w500.colorExt(AppRole.textPrimary),
              ),
            ),
            child: CupertinoPicker(
              itemExtent: 40,
              scrollController: isFirstOpen == true ? FixedExtentScrollController(initialItem: -1) : null,
              selectionOverlay: const CupertinoPickerDefaultSelectionOverlay(background: ColorManager.transparent),
              onSelectedItemChanged: onChanged,
              children: children,
            ),
          ),
        ),
      ],
    ),
  );
}
