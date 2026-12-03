import 'package:general/src/core/base/slots.dart';

/// The profile's blocked-list row, as the profile registered it in the settings registry (`profile_blocked_list`):
/// its title key and what it opens. Null while that feature is not in the app, so a look draws no row.
/// The looks know the row by its id only; the screen and the route are the profile's.
SettingsEntry? meBlockedListEntry() {
  for (final entry in settingsEntries.visible()) {
    if (entry.id == 'profile_blocked_list') return entry;
  }
  return null;
}
