
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/profile/presentation/common/profile_field_error.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/fetch_my_country_uc.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/country_entity.dart';
import 'package:general/src/features/profile/personal_data/presentation/country_page.dart';
import 'package:general/src/features/profile/personal_data/presentation/widgets/country_flag_widget.dart';
import 'package:general/src/features/profile/personal_data/country_strings.dart';

/// The key the picked country goes to the server under on the sign-up call.
const String countryFieldKey = 'country_id';

/// The country the sign-up form asks for (`add_info.fields`): required, picked on the country screen (which stores
/// nothing: the form sends it with the rest).
/// Whether the sign-up form asks for a country. In the server's `auto` mode the country comes from the IP, so the form
/// does not ask, unless the IP named none (`country_required`). Unknown (not read yet, or the read failed) asks.
bool _askCountry = true;

final PlaceEntry userCountryFieldEntry = PlaceEntry(id: 'country', feature: 'profile', order: 20, data: {
  'builder': ((BuildContext context, Map<String, Object?> args) => _CountryField(
        onChanged: args['set'] as void Function(String, String?),
        errors: args['errors'],
      )) as PlaceWidgetBuilder,
  'check': (Map<String, String> values) =>
      _askCountry && (values[countryFieldKey] ?? '').isEmpty ? UserCountryStrings.country : null,
});

class _CountryField extends StatefulWidget {
  const _CountryField({required this.onChanged, this.errors});

  final void Function(String key, String? value) onChanged;

  /// The refusals of the last save (field to messages), when the form has them.
  final Object? errors;

  @override
  State<_CountryField> createState() => _CountryFieldState();
}

class _CountryFieldState extends State<_CountryField> {
  CountryEntity? _picked;
  bool _ask = true;

  @override
  void initState() {
    super.initState();
    _readMode();
  }

  Future<void> _readMode() async {
    final result = await di<FetchMyCountryUc>()(PlatformDispatcher.instance.locale.countryCode);
    if (!mounted) return;
    result.fold((_) {}, (r) {
      final mine = r.data;
      if (mine == null) return;
      _askCountry = !(mine.mode == 'auto' && !mine.required);
      setState(() => _ask = _askCountry);
    });
  }

  Future<void> _open() async {
    final country = await Navigator.of(context).push<CountryEntity>(
      MaterialPageRoute(builder: (_) => const CountryPickerPage(pickOnly: true)),
    );
    if (country == null || !mounted) return;
    setState(() => _picked = country);
    widget.onChanged(countryFieldKey, '${country.id}');
  }

  @override
  Widget build(BuildContext context) {
    if (!_ask) return const SizedBox.shrink();
    final country = _picked;
    final field = InkWell(
      onTap: _open,
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: UserCountryStrings.country.tr(),
          suffixIcon: const Icon(Icons.keyboard_arrow_down),
        ),
        child: country == null
            ? Text(UserCountryStrings.country.tr(),
                style: context.bodyMedium.colorExt(ColorManager.secondaryText))
            : Row(children: [
                CountryFlagWidget(iso: country.iso, fallbackUrl: country.photo, height: 22.h, width: 22.h),
                10.wBox,
                Expanded(
                  child: Text(country.name ?? '',
                      style: context.bodyMedium.colorExt(ColorManager.textPrimary)),
                ),
              ]),
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [field, ProfileFieldError(errors: widget.errors, field: countryFieldKey)],
    );
  }
}
