/// The server paths of the personal_data feature.
abstract final class UserCountryEndPoints {
  /// The country catalog (every enabled country, names in all languages). Open to signed-out users: sign-up reads it.
  static const countries = "/auth/all-countries";

  /// The signed-in user's own country: GET reads it (and the suggestion to pre-select), PUT sets it.
  static const myCountry = "/me/country";
}
