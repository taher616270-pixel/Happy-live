import 'dart:async';
import 'package:general/src/features/profile/personal_data/country_routes.dart';
import 'package:general/src/features/profile/personal_data/country_strings.dart';

import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/presentation/widgets/country_flag_widget.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/profile/profile_edit_row.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/set_my_country_uc.dart';
import 'package:general/src/features/profile/personal_data/presentation/bloc/countries_bloc.dart';

/// What the personal_data feature puts in the places the rest of the app reads by key:
///  * `country.picker`        data `selected` (the country picked on the home), `items` (the list), ops `clear`, `reload`,
///                            `ensure_loaded`, `select` (`id`: picks that country of the list, as the V-One home's Global sheet does), `open` (`context`,
///                            the screen the user picks their country on -> `{ok, changed}`)
///  * `add_info.fields`       the country the sign-up form asks for (registered by the module, see add_info_country_field.dart)
///  * `user.flag`             builder: the user's flag (args `user`, or plain `iso`/`photo`/`hidden`; `height`, `width`, `cover`, `padEnd`, `gap`, `ignoreHidden`)
///  * `user.country`          op `save`: the country just picked also becomes the user's own
final ValueNotifier<Map<String, Object?>?> _selected = ValueNotifier<Map<String, Object?>?>(null);
final ValueNotifier<List<Map<String, Object?>>> _countries = ValueNotifier<List<Map<String, Object?>>>(const []);
StreamSubscription<CountriesState>? _selectedSub;

bool _bound = false;

/// Starts following the bloc the first time someone asks the feature for something (the bloc is built then, not when the module registers).
void _followBloc() {
  if (_bound) return;
  _bound = true;
  _selectedSub?.cancel();
  final bloc = di<CountriesBloc>();
  _selected.value = bloc.state.countryEntity?.toPlain();
  _countries.value = [for (final c in bloc.state.countries) c.toPlain()];
  _selectedSub = bloc.stream.listen((s) {
    _selected.value = s.countryEntity?.toPlain();
    _countries.value = [for (final c in s.countries) c.toPlain()];
  });
}

Future<Map<String, Object?>> _pickerCall(Map<String, Object?> args) async {
  _followBloc();
  final bloc = di<CountriesBloc>();
  switch (args['op']) {
    case 'clear':
      bloc.add(const SelectedCountryEvent(isNullCountry: true));
    case 'reload':
      bloc.add(const FetchCountriesEvent());
    case 'ensure_loaded':
      ensureCountriesLoaded();
    case 'select':
      final id = args['id'] is int ? args['id'] as int : int.tryParse('${args['id'] ?? ''}');
      for (final c in bloc.state.countries) {
        if (c.id == id) bloc.add(SelectedCountryEvent(countryEntity: c));
      }
    case 'open':
      final context = args['context'] as BuildContext;
      final changed = await Navigator.pushNamed<bool>(context, UserCountryRoutes.countriesScreen);
      return <String, Object?>{'ok': true, 'changed': changed == true};
  }
  return const <String, Object?>{'ok': true};
}

/// The user's own country as the kept keys carry it.
Map<String, dynamic> get _ownCountry => MyDataModel.getInstance().extras.object('country') ?? const <String, dynamic>{};

Map<String, Object?> _mine() => {
      'id': _ownCountry['id'] is int ? _ownCountry['id'] : int.tryParse('${_ownCountry['id'] ?? ''}'),
      'name': _ownCountry['name']?.toString(),
      'nameEn': _ownCountry['e_name']?.toString(),
      'iso': _ownCountry['iso']?.toString(),
    };

void registerUserCountryPlaces() {
  _bound = false;
  Places.register(
    'country.picker',
    PlaceEntry(id: 'country', feature: 'profile', data: {
      'selected': _selected,
      'mine': _mine,
      'items': _countries,
      'call': _pickerCall,
    }),
  );
  Places.register(
    'user.flag',
    PlaceEntry(id: 'country', feature: 'profile', data: {
      'builder': ((BuildContext context, Map<String, Object?> args) => userFlag(
            context,
            user: args['user'] as UserEntity?,
            iso: args['iso']?.toString(),
            photo: args['photo']?.toString(),
            hidden: args['hidden'] == true,
            ignoreHidden: args['ignoreHidden'] == true,
            height: args['height'] as double?,
            width: args['width'] as double?,
            radius: (args['radius'] as double?) ?? 3,
            cover: args['cover'] == true,
            padEnd: (args['padEnd'] as double?) ?? 0,
            gap: (args['gap'] as double?) ?? 0,
          )),
    }),
  );
  Places.register(
    'user.country',
    PlaceEntry(id: 'country', feature: 'profile', data: {
      'call': (Map<String, Object?> args) async {
        if (args['op'] == 'save') {
          await saveUserCountry();
        }
        return const <String, Object?>{'ok': true};
      },
    }),
  );
}

/// The user's flag (a user, or plain `iso` / `photo` / `hidden`); nothing when there is none to draw or the user hid it.
Widget userFlag(
  BuildContext context, {
  UserEntity? user,
  String? iso,
  String? photo,
  bool hidden = false,
  bool ignoreHidden = false,
  double? height,
  double? width,
  double radius = 3,
  bool cover = false,
  double padEnd = 0,
  double gap = 0,
}) {
  final country = user?.extras.object('country') ?? const <String, dynamic>{};
  iso ??= country['iso']?.toString();
  photo ??= country['flag']?.toString();
  if (!CountryFlagWidget.canRender(iso: iso, fallbackUrl: photo)) return const SizedBox.shrink();
  if (user != null) hidden = parseValue<bool>(user.extras.raw('country_hidden'), false);
  if (!ignoreHidden && hidden) return const SizedBox.shrink();
  final flag = CountryFlagWidget(
    iso: iso,
    fallbackUrl: photo,
    height: height,
    width: width,
    radius: radius,
    boxFit: cover ? BoxFit.cover : null,
  );
  if (padEnd == 0 && gap == 0) return flag;
  return Padding(
    padding: EdgeInsetsDirectional.only(end: padEnd),
    child: Row(mainAxisSize: MainAxisSize.min, children: [flag, if (gap > 0) SizedBox(width: gap)]),
  );
}

/// The country row of the profile's edit screen ([row]: how the screen draws a row).
Widget countryEditRow(BuildContext context, EditRowBuilder row) {
  final own = MyDataModel.getInstance().extras.object('country') ?? const <String, dynamic>{};
  return row(
    title: ((own['iso'] ?? '').toString()).isNotEmpty ? own['iso'].toString() : (own['flag'] ?? '').toString(),
    subtitle: UserCountryStrings.countryLabel.tr(),
    isFlagIcon: true,
    // The same country screen sign-up ends on; it pops true once the new country is stored.
    onTap: () async {
      // A country the server set itself (`country_locked`) shows but never changes.
      if (MyDataModel.getInstance().extras.flag('country_locked')) {
        AppToast.error(context, UserCountryStrings.notEditable.tr());
        return;
      }
      final changed = await Navigator.pushNamed<bool>(context, UserCountryRoutes.countriesScreen);
      if (changed == true) {
        di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
      }
    },
  );
}

/// Reads the world list once (the edit screen's country row needs it before the user taps it).
void ensureCountriesLoaded() {
  final bloc = di<CountriesBloc>();
  if (!bloc.state.requestState.isLoaded) bloc.add(const FetchCountriesEvent());
}

/// Saves the country picked on the filter as the user's own (the withdrawal forms ask for it).
Future<void> saveUserCountry() async {
  final id = di<CountriesBloc>().state.countryEntity?.id;
  if (id == null) return;
  await di<SetMyCountryUc>()(id);
}
