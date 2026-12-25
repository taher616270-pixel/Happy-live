import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/profile/presentation/common/profile_field_error.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/personal_data_strings.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/edit_info_screen/bloc/edit_information/edit_information_bloc.dart';
import 'package:general/src/features/profile/profile_edit_row.dart';

/// The key the date of birth goes to the server under, on the sign-up form and on the profile update.
const String birthdayFieldKey = 'birthday';

/// Under 18 on today's date.
bool _isUnderAge(DateTime birthDate) {
  final today = DateTime.now();
  final age = today.year - birthDate.year;
  if (birthDate.month > today.month || (birthDate.month == today.month && birthDate.day > today.day)) {
    return age - 1 < 18;
  }
  return age < 18;
}

DateTime? _parse(String value) => DateTime.tryParse(Methods().convertNumerals(value, toEnglish: true));

/// What the profile puts in the places the rest of the app reads by key:
///  * `add_info.fields`   builder + check: the required date of birth under the gender of the sign-up form
final PlaceEntry birthdayFieldEntry = PlaceEntry(id: 'birthday', feature: 'profile', order: 10, data: {
  'builder': ((BuildContext context, Map<String, Object?> args) => _BirthdayField(
        value: (args['values'] as Map<String, String>?)?[birthdayFieldKey] ?? '',
        onChanged: args['set'] as void Function(String, String?),
        errors: args['errors'],
      )) as PlaceWidgetBuilder,
  'check': (Map<String, String> values) {
    final value = values[birthdayFieldKey] ?? '';
    if (value.isEmpty) return PersonalDataStrings.selectBirthday;
    final date = _parse(value);
    if (date == null || _isUnderAge(date)) return PersonalDataStrings.userUnder18;
    return null;
  },
});

/// The birthday row of the profile's edit screen ([row]: how the screen draws a row).
Widget birthdayEditRow(BuildContext context, EditRowBuilder row) {
  final current = MyDataModel.getInstance().profile?.birthday ?? '';
  return row(
    title: current,
    subtitle: PersonalDataStrings.birthDay.tr(),
    isFlagIcon: false,
    onTap: () async {
      di<EditInformationBloc>().add(AssignInformationEvent());
      final picked = await AppDatePicker.show(
        context,
        initial: _parse(current) ?? DateTime.now(),
        title: PersonalDataStrings.modifyBirthday.tr(),
      );
      if (picked == null || !context.mounted) return;
      if (_isUnderAge(picked)) {
        AppToast.error(context, PersonalDataStrings.userUnder18.tr());
        return;
      }
      di<EditInformationBloc>().add(
        EditInformationEvent(extraFields: {birthdayFieldKey: DateFormat('yyyy-MM-dd').format(picked)}),
      );
    },
  );
}

class _BirthdayField extends StatefulWidget {
  const _BirthdayField({required this.value, required this.onChanged, this.errors});

  final String value;
  final void Function(String key, String? value) onChanged;

  /// The refusals of the last save (field to messages), when the form has them.
  final Object? errors;

  @override
  State<_BirthdayField> createState() => _BirthdayFieldState();
}

class _BirthdayFieldState extends State<_BirthdayField> {
  late final TextEditingController _controller = TextEditingController(text: widget.value);

  @override
  void didUpdateWidget(_BirthdayField old) {
    super.didUpdateWidget(old);
    if (_controller.text != widget.value) _controller.text = widget.value;
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final field = AppTextField.styled(
      _controller.text.isEmpty ? PersonalDataStrings.birthday.tr() : _controller.text,
      label: TextWidget(
        PersonalDataStrings.birthday.tr(),
        style: context.bodyLarge.colorExt(ColorManager.secondaryText),
      ),
      controller: _controller,
      textColor: ColorManager.textPrimary,
      hintStyle: context.bodyMedium.colorExt(ColorManager.secondaryText),
      suffixColor: AppRole.actionInk,
      prefixColor: AppRole.actionInk,
      readOnly: true,
      enabledBorder: UnderlineInputBorder(borderSide: BorderSide(color: ColorManager.cardBorderColor)),
      focusedBorder: UnderlineInputBorder(borderSide: BorderSide(color: AppRole.actionInk)),
      errorBorder: UnderlineInputBorder(borderSide: BorderSide(color: AppRole.danger)),
      onTap: () async {
        final now = DateTime.now();
        final picked = await AppDatePicker.show(
          context,
          // Empty starts 25 years back (an adult date the wheel can move
          // from), never today, and the wheel cannot pass today.
          initial: _parse(_controller.text) ?? DateTime(now.year - 25, now.month, now.day),
          max: now,
          title: PersonalDataStrings.modifyBirthday.tr(),
        );
        if (picked != null) widget.onChanged(birthdayFieldKey, DateFormat("yyyy-MM-dd").format(picked));
      },
      validator: (value) {
        if (value == null || value.isEmpty) return StringManager.requiredField.tr();
        return null;
      },
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [field, ProfileFieldError(errors: widget.errors, field: birthdayFieldKey)],
    );
  }
}
