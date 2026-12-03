import 'package:flutter/cupertino.dart';
import 'package:general/src/core/index.dart';

/// The one date picker: a bottom sheet with a wheel, a title and cancel /
/// confirm buttons. [show] resolves to the chosen date, or null when the person
/// cancelled or dismissed the sheet, so nothing changes unless they confirm.
abstract final class AppDatePicker {
  static Future<DateTime?> show(
    BuildContext context, {
    DateTime? initial,
    DateTime? min,
    DateTime? max,
    String? title,
  }) {
    final DateTime start = initial ?? DateTime.now();
    return showAppBottomSheet<DateTime>(
      context,
      child: _DatePickerBody(
        initial: start,
        min: min,
        max: max,
        title: title,
      ),
    );
  }
}

class _DatePickerBody extends StatefulWidget {
  const _DatePickerBody({
    required this.initial,
    this.min,
    this.max,
    this.title,
  });

  final DateTime initial;
  final DateTime? min;
  final DateTime? max;
  final String? title;

  @override
  State<_DatePickerBody> createState() => _DatePickerBodyState();
}

class _DatePickerBodyState extends State<_DatePickerBody> {
  late DateTime _value = widget.initial;

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              AppButton(
                label: StringManager.cancel.tr(),
                onPressed: () => Navigator.of(context).pop(),
                variant: AppButtonVariant.ghost,
                size: AppButtonSize.sm,
                expand: false,
              ),
              if (widget.title != null)
                Flexible(
                  child: TextWidget(
                    widget.title!,
                    textAlign: TextAlign.center,
                    style: context.bodyMedium.size(16).bold.colorExt(
                      AppRole.textPrimary,
                    ),
                  ),
                ),
              AppButton(
                label: StringManager.confirm.tr(),
                onPressed: () => Navigator.of(context).pop(_value),
                variant: AppButtonVariant.ghost,
                size: AppButtonSize.sm,
                expand: false,
              ),
            ],
          ),
        ),
        SizedBox(
          height: 220.h,
          child: CupertinoTheme(
            data: CupertinoThemeData(
              brightness: ColorManager.palette.isDark
                  ? Brightness.dark
                  : Brightness.light,
              textTheme: CupertinoTextThemeData(
                dateTimePickerTextStyle: context.titleLarge
                    .colorExt(AppRole.textPrimary)
                    .size(16)
                    .w500,
              ),
            ),
            child: CupertinoDatePicker(
              mode: CupertinoDatePickerMode.date,
              initialDateTime: widget.initial,
              minimumDate: widget.min,
              maximumDate: widget.max,
              onDateTimeChanged: (value) => _value = value,
            ),
          ),
        ),
        AppSpace.lg.hBox,
      ],
    );
  }
}
