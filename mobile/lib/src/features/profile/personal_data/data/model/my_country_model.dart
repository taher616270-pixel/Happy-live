import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/data/model/country_model.dart';

/// The signed-in user's country, plus the one to pre-select while none is
/// chosen yet (the server works it out from the account's phone code, then the
/// device's region; it is never stored).
class MyCountryModel extends Equatable {
  const MyCountryModel({this.country, this.suggested, this.required = false, this.editable = true, this.mode = 'user'});

  final CountryModel? country;
  final CountryModel? suggested;

  /// The server's country mode: [required] (no country yet and it must be picked before going on), [editable] false (a country the server set can never change).
  final bool required;
  final bool editable;

  /// `user` (the person picks) or `auto` (taken from the IP at sign-up).
  final String mode;

  factory MyCountryModel.fromJson(Map<String, dynamic> json) {
    CountryModel? read(dynamic value) =>
        value is Map<String, dynamic> ? CountryModel.fromJson(value) : null;
    return MyCountryModel(
      country: read(json['country']),
      suggested: read(json['suggested']),
      required: json['required'] == true,
      editable: json['editable'] != false,
      mode: json['mode'] == 'auto' ? 'auto' : 'user',
    );
  }

  @override
  List<Object?> get props => [country, suggested, required, editable, mode];
}
