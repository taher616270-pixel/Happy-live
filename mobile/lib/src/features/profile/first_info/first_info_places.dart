/// The place whose entries add a field to the details form ("tell us about yourself", the profile's own screen: it asks the name,
/// the photo and the gender). An entry's `id` is the name the server lists in `missing_info` for it (`birthday`, `country`): the form shows the entry
/// only while its id is missing. Its data `builder` is a [PlaceWidgetBuilder] (args `values`: the fields typed so far, a
/// `Map<String, String>`; `set`: `void Function(String key, String? value)` to put or clear one; `errors`: what the server refused in the last
/// save, a `Map<String, List<String>>` of field name to messages, empty until a save is refused) and the optional
/// `check` is a `String? Function(Map<String, String> values)` that returns the message key refusing the
/// form, or null. The fields are sent with the profile update under their keys.
const String profileInfoFieldsPlace = 'add_info.fields';
