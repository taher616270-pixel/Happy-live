import 'package:flutter/painting.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/utils/methods.dart';

/// How a user's name is dressed: the picture beside the name, the colour of
/// the name, a grade number. The base only carries the values; whichever feature
/// owns them fills [userLookPlace] and says where in the user's extras its
/// object lives and how to read it.
class UserLook {
  const UserLook({
    this.emblem = '',
    this.nameColor = '',
    this.color = '',
    this.grade = 0,
    this.exists = false,
  });

  static const UserLook none = UserLook();

  /// The picture drawn beside the name; '' when there is none.
  final String emblem;

  /// The name's colour as the server sends it (`#RRGGBB`), '' when plain.
  final String nameColor;
  final String color;
  final int grade;

  /// The user has a look at all (the owning feature found its object).
  final bool exists;

  /// The name is drawn with the shimmering colour.
  bool get shimmers => nameColor.startsWith('#');

  Color? get nameTint => Methods.safeHexColor(nameColor);

  /// The look the user's extras describe, [none] when nobody fills the place.
  static UserLook of(UserExtras? extras) {
    if (extras == null) return none;
    for (final entry in Places.entries(userLookPlace)) {
      final key = entry.get<String>('key');
      final read = entry.get<UserLook Function(Map<String, dynamic>)>('read');
      final object = key == null ? null : extras.object(key);
      if (read != null && object != null) return read(object);
    }
    return none;
  }

  /// The colour the server sent for this user's name (`#RRGGBB`), '' when plain or when nobody fills the place.
  static String nameColorOf(UserExtras? extras) {
    if (extras == null) return '';
    for (final entry in Places.entries(userLookPlace)) {
      final read = entry.get<String Function(UserExtras)>('nameColorOf');
      if (read != null) return read(extras);
    }
    return '';
  }

  /// The user's name is drawn coloured (the server flagged it), false when nobody fills the place.
  static bool hasColoredName(UserExtras? extras) {
    if (extras == null) return false;
    for (final entry in Places.entries(userLookPlace)) {
      final read = entry.get<bool Function(UserExtras)>('hasColoredName');
      if (read != null) return read(extras);
    }
    return false;
  }

  /// The look an already-extracted object describes (a nested answer of a row).
  static UserLook fromObject(Object? object) {
    if (object is! Map) return none;
    for (final entry in Places.entries(userLookPlace)) {
      final read = entry.get<UserLook Function(Map<String, dynamic>)>('read');
      if (read != null) return read(Map<String, dynamic>.from(object));
    }
    return none;
  }
}

/// The place whose entries read a [UserLook]: data `key` is the extras key of
/// the object, data `read` turns that object into the look.
const String userLookPlace = 'user.look';
