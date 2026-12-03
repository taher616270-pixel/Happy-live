
import 'package:general/src/core/index.dart';

class CustomSearchBar extends StatelessWidget {
  const CustomSearchBar({
    super.key,
    required this.onChanged,
    this.onSubmit,
    this.controller,
    this.onEditingComplete,
    this.hint,
  });

  final void Function(String)? onSubmit;
  final void Function(String?)? onChanged;
  final void Function()? onEditingComplete;
  final TextEditingController? controller;

  /// Null: the default prompt (search by name or ID).
  final String? hint;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 35.h,
      margin: context.paddingSymmetric(horizontal: 10),
      decoration: BoxDecoration(
        borderRadius: 30.radius,
      ),
      child: AppTextField.styled(
        onEditingComplete: onEditingComplete,
        hint ?? StringManager.searchByNameOrId.tr(),
        controller: controller,
        keyboardType: TextInputType.text,
        // Theme card surface, so it follows the dark and light looks.
        fillColor: ColorManager.surfaceCardColor,
        onChanged: onChanged,
        textInputAction: TextInputAction.search,
        onSubmitted: onSubmit,
        textColor: ColorManager.textPrimary,
        border: OutlineInputBorder(
          borderSide: BorderSide(
            color: ColorManager.surfaceCardColor,
            width: 1,
          ),
          borderRadius: 30.radius,
        ),
        focusedBorder: OutlineInputBorder(
          borderSide: BorderSide(
            color: ColorManager.surfaceCardColor,
            width: 1,
          ),
          borderRadius: 30.radius,
        ),
        enabledBorder: OutlineInputBorder(
          borderSide: BorderSide(
            color: ColorManager.surfaceCardColor,
            width: 1,
          ),
          borderRadius: 30.radius,
        ),
        errorBorder: OutlineInputBorder(
          borderSide: BorderSide(
            color: AppRole.danger,
            width: 1,
          ),
          borderRadius: 30.radius,
        ),
        suffixIcon: InkWell(
          onTap: () {
            controller?.clear();
            onChanged?.call('');
          },
          child: Icon(
            Icons.cancel,
            color: AppRole.textSecondary,
            size: 15.r,
          ),
        ),
        prefixIcon: Icon(
          Icons.search,
          color: AppRole.textSecondary,
        ),
        hintStyle: context.bodyMedium.colorExt(AppRole.textSecondary),
        contentPadding: context.paddingOnly(
          top: 0,
          end: 0,
          bottom: 0,
          start: 0,
        ),
      ),
    );
  }
}
