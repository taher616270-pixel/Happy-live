import 'package:general/src/core/index.dart';

/// What the server said about one field of a refused form (its text, already in the user's language), drawn under that field.
/// The form hands the refusals to the sign-up fields as `errors` (field name to messages); nothing is drawn when the field has none.
class ProfileFieldError extends StatelessWidget {
  const ProfileFieldError({
    super.key,
    required this.errors,
    required this.field,
  });

  final Object? errors;
  final String field;

  /// The messages of [field] in an `errors` value of a form's arguments (a map of field to list of text).
  static List<String> of(Object? errors, String field) {
    if (errors is! Map) return const [];
    final value = errors[field];
    if (value is List) {
      return value.whereType<String>().where((m) => m.isNotEmpty).toList();
    }
    if (value is String && value.isNotEmpty) {
      return [value];
    }
    return const [];
  }

  @override
  Widget build(BuildContext context) {
    final messages = of(errors, field);
    if (messages.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: EdgeInsetsDirectional.only(top: AppSpace.xs.h),
      child: Text(
        messages.join('\n'),
        key: ValueKey('field_error_$field'),
        style: context.bodySmall.colorExt(AppRole.dangerText),
      ),
    );
  }
}
