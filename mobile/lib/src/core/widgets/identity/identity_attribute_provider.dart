import 'dart:async';

import 'package:general/src/core/base/slot_registry.dart';

/// A place that already holds a person's identity values as plain text attributes (the server wrote them into the session the
/// person joined with), so the identity rows can be drawn from them without asking the server again.
///
/// The base does not know who registers one: any place that keeps such attributes does, and gives its own [order] (the highest
/// one that has an answer for a user wins).
abstract class IdentityAttributeProvider implements SlotEntry {
  /// The attributes held for [userId] (key -> text), or null when this provider has nothing for the user right now
  /// (not connected, the user is not there). An empty map is an answer: the user is known and has none.
  Map<String, String>? attributesOf(String userId);

  /// The ids of the users whose attributes changed (someone joined, a value was rewritten, someone left). A row listening to that user is
  /// built again from the new attributes (no read of the server).
  ///
  /// A provider MUST send the user's id when the user leaves too (the session ends, he goes away): that is how the directory learns the
  /// answer built from these attributes is no longer kept up and reads the server at the next ask. A covered answer is also trusted at
  /// most [IdentityDirectory.attributesTtl], only as a guard.
  Stream<String> get changes;
}

final SlotRegistry<IdentityAttributeProvider> identityAttributeProviders = SlotRegistry<IdentityAttributeProvider>('identity.attributes');

/// The attribute keys the identity values are written under. A key is at most 8 characters (the engine's limit), so the name
/// colour is `ncolor`; older peers wrote it as `name_color_name`, which is still read.
abstract final class IdentityAttributeKeys {
  static const String nameColor = 'ncolor';
  static const String legacyNameColor = 'name_color_name';

  /// The name colour in [attributes]: `ncolor`, else the legacy key, else an empty text.
  static String nameColorOf(Map<String, String> attributes) {
    final value = attributes[nameColor];
    if (value != null && value.isNotEmpty) return value;
    return attributes[legacyNameColor] ?? '';
  }
}
