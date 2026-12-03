part of 'app_text_field.dart';

/// The one search box: 48 dp, fully rounded, sunken fill with no border until it
/// has focus, a search icon at the start and a clear button once something is
/// typed. Typed text uses the normal ink, the hint is dimmed.
class AppSearchField extends StatelessWidget {
  const AppSearchField({
    super.key,
    this.controller,
    this.hint,
    this.focusNode,
    this.onChanged,
    this.onSubmitted,
    this.autofocus = false,
    this.compact = false,
    this.overHeader = false,
    this.onClose,
  });

  final TextEditingController? controller;

  /// Localisation key or text; defaults to the app's "Search".
  final String? hint;
  final FocusNode? focusNode;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;
  final bool autofocus;

  /// Transparent, 30 dp tall, outlined: for dark sheets.
  final bool compact;

  /// The field lies on the theme's header: see-through white fill, thin white edge, the header's ink ([ThemeHeader.searchFill]); the header shows through it.
  final bool overHeader;

  /// Always shows the X; it clears the text then calls this (e.g. to close the bar).
  final VoidCallback? onClose;

  @override
  Widget build(BuildContext context) {
    return AppTextField._search(
      controller: controller,
      hint: hint ?? StringManager.search,
      focusNode: focusNode,
      onChanged: onChanged,
      onSubmitted: onSubmitted,
      autofocus: autofocus,
      compact: compact,
      overHeader: overHeader,
      onClose: onClose,
    );
  }
}
