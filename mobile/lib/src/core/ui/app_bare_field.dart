import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/core/ui/app_tokens.dart';

/// A text field with no frame and no fill, for a screen that draws its own container around it (the reply bar over a story).
/// The caller gives the ink and the hint ink, so a fixed-dark screen keeps its own colours in any look.
class AppBareField extends StatelessWidget {
  const AppBareField({
    super.key,
    required this.controller,
    required this.ink,
    required this.hintInk,
    this.focusNode,
    this.hint,
    this.minLines = 1,
    this.maxLines = 3,
    this.textCapitalization = TextCapitalization.sentences,
    this.onChanged,
  });

  final TextEditingController controller;
  final Color ink;
  final Color hintInk;
  final FocusNode? focusNode;
  final String? hint;
  final int minLines;
  final int maxLines;
  final TextCapitalization textCapitalization;
  final ValueChanged<String>? onChanged;

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: controller,
      focusNode: focusNode,
      minLines: minLines,
      maxLines: maxLines,
      textCapitalization: textCapitalization,
      onChanged: onChanged,
      style: context.bodyMedium.colorExt(ink),
      cursorColor: ink,
      decoration: InputDecoration(
        filled: false,
        border: InputBorder.none,
        enabledBorder: InputBorder.none,
        focusedBorder: InputBorder.none,
        disabledBorder: InputBorder.none,
        errorBorder: InputBorder.none,
        focusedErrorBorder: InputBorder.none,
        isDense: true,
        hintText: hint,
        hintStyle: context.bodyMedium.colorExt(hintInk),
        contentPadding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
      ),
    );
  }
}
