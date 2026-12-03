import 'package:general/src/core/index.dart';

/// One choice of an [AppSelectField].
class AppSelectOption<T> {
  const AppSelectOption({required this.value, required this.label});

  final T value;

  /// Localisation key or text.
  final String label;
}

/// A field that shows the current choice and opens a picker on tap, so
/// nobody types a gender, a country or a date. It looks like [AppTextField]
/// with a chevron. [AppSelectField] opens a sheet of [options];
/// [AppSelectField.date] opens [AppDatePicker].
class AppSelectField<T> extends StatefulWidget {
  const AppSelectField({
    super.key,
    required List<AppSelectOption<T>> this.options,
    required this.value,
    required ValueChanged<T> this.onChanged,
    this.label,
    this.hint,
    this.errorText,
    this.enabled = true,
    this.sheetTitle,
  }) : min = null,
       max = null;

  const AppSelectField.date({
    super.key,
    required DateTime? value,
    required ValueChanged<DateTime> onChanged,
    this.label,
    this.hint,
    this.errorText,
    this.enabled = true,
    this.min,
    this.max,
    this.sheetTitle,
  }) : options = null,
       value = value as T?,
       onChanged = onChanged as ValueChanged<T>?;

  final List<AppSelectOption<T>>? options;
  final T? value;
  final ValueChanged<T>? onChanged;
  final String? label;
  final String? hint;
  final String? errorText;
  final bool enabled;
  final String? sheetTitle;
  final DateTime? min;
  final DateTime? max;

  @override
  State<AppSelectField<T>> createState() => _AppSelectFieldState<T>();
}

class _AppSelectFieldState<T> extends State<AppSelectField<T>> {
  final TextEditingController _text = TextEditingController();

  String get _display {
    final v = widget.value;
    if (v == null) return '';
    final options = widget.options;
    if (options == null) {
      final d = v as DateTime;
      return '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
    }
    for (final o in options) {
      if (o.value == v) return tr(o.label);
    }
    return '';
  }

  @override
  void initState() {
    super.initState();
    _text.text = _display;
  }

  @override
  void didUpdateWidget(AppSelectField<T> old) {
    super.didUpdateWidget(old);
    _text.text = _display;
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _open() async {
    if (!widget.enabled) return;
    final options = widget.options;
    if (options == null) {
      final picked = await AppDatePicker.show(
        context,
        initial: widget.value as DateTime?,
        min: widget.min,
        max: widget.max,
        title: widget.sheetTitle,
      );
      if (picked != null) widget.onChanged?.call(picked as T);
      return;
    }
    final picked = await showAppBottomSheet<T>(
      context,
      title: widget.sheetTitle ?? widget.label,
      child: ListView(
        shrinkWrap: true,
        children: [
          for (final o in options)
            ListTile(
              title: TextWidget(
                o.label,
                style: context.bodyLarge.colorExt(AppRole.textPrimary),
              ),
              trailing: o.value == widget.value
                  ? Icon(Icons.check, color: AppRole.accentEdge)
                  : null,
              onTap: () => Navigator.of(context).pop(o.value),
            ),
        ],
      ),
    );
    if (picked != null) widget.onChanged?.call(picked);
  }

  @override
  Widget build(BuildContext context) {
    return AppTextField(
      controller: _text,
      label: widget.label,
      hint: widget.hint,
      errorText: widget.errorText,
      enabled: widget.enabled,
      readOnly: true,
      onTap: _open,
      suffix: Icon(
        widget.options == null
            ? Icons.calendar_today_outlined
            : Icons.keyboard_arrow_down,
      ),
    );
  }
}
