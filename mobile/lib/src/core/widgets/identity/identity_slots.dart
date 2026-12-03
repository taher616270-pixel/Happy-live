import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/base/user_fields.dart';

/// Who an identity row is drawn for: plain values, so a screen with any user model fills it and the base knows no feature.
class IdentitySubject {
  const IdentitySubject({
    this.userId,
    this.name,
    this.image,
    this.publicId = '',
    this.extras = UserExtras.none,
    this.flagIso,
    this.flagImage,
    this.flagHidden = false,
    this.age,
    this.gender,
    this.loaded = const <String, Map<String, Object?>>{},
  });

  final String? userId;

  /// The name and the face of the user, for a card that draws him (the couple's card).
  final String? name;
  final String? image;

  /// The ID the screens draw (`publicId`, or the special ID). Never the long account `uuid`.
  final String publicId;

  /// The kept fields of the user: a filler of the public ID place reads its own from here.
  final UserExtras extras;
  final String? flagIso;
  final String? flagImage;
  final bool flagHidden;

  /// 0 or null: the number is left out and the gender mark stays.
  final int? age;

  /// 1 male, 2 female; anything else is unknown and the age/gender chip is not drawn.
  final int? gender;

  /// What the data sources ([identityDataSources]) read for this user in one batch for the visible rows, by source id. Empty until the batch lands.
  final Map<String, Map<String, Object?>> loaded;

  IdentitySubject withLoaded(Map<String, Map<String, Object?>> data) => IdentitySubject(
        userId: userId,
        name: name,
        image: image,
        publicId: publicId,
        extras: extras,
        flagIso: flagIso,
        flagImage: flagImage,
        flagHidden: flagHidden,
        age: age,
        gender: gender,
        loaded: data,
      );
}

/// How the row paints its chips, handed to a feature's builder so what it puts inside reads on the chip.
class IdentityChipStyle {
  const IdentityChipStyle({
    required this.fill,
    required this.border,
    required this.ink,
    required this.height,
    required this.iconSize,
    required this.fontSize,
    required this.padH,
    required this.dense,
    required this.onPhoto,
    required this.copyable,
  });

  final Color fill;
  final Color border;
  final Color ink;
  final double height;
  final double iconSize;
  final double fontSize;
  final double padH;
  final bool dense;
  final bool onPhoto;
  final bool copyable;
}

/// What a feature puts inside a chip. The row draws the pill (fill, border, height, font); a feature gives the content only.
/// [fill] / [border] are for the one case that needs it: a special ID whose own colours would not read on the chip fill.
class IdentityChipContent {
  const IdentityChipContent({this.leading, this.label, this.child, this.ltr = false, this.fill, this.border});

  /// An icon or a picture, already sized to [IdentityChipStyle.iconSize].
  final Widget? leading;
  final String? label;
  final Widget? child;

  /// Numbers and Latin text (an ID, Lv.N) stay left-to-right in an Arabic row.
  final bool ltr;
  final Color? fill;
  final Color? border;

  bool get isEmpty => leading == null && (label == null || label!.isEmpty) && child == null;
}

typedef IdentityChipBuilder = IdentityChipContent? Function(BuildContext context, IdentitySubject subject, IdentityChipStyle style);

/// A chip a feature adds to the identity row: `id` (order 10, a special ID) and `tail` (order 40, the last chip). The base owns the flag (20) and age/gender (30).
class IdentityChipEntry implements SlotEntry {
  const IdentityChipEntry({required this.id, required this.order, required this.builder, this.feature});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final IdentityChipBuilder builder;
}

final SlotRegistry<IdentityChipEntry> identityChips = SlotRegistry<IdentityChipEntry>('identity.chip');

/// The pictures of the items row (a feature): each one is drawn in a 32x32 box. Empty: the row takes no room.
class IdentityStripEntry implements SlotEntry {
  const IdentityStripEntry({required this.id, required this.order, required this.builder, this.feature});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final List<Widget>? Function(BuildContext context, IdentitySubject subject) builder;
}

final SlotRegistry<IdentityStripEntry> identityStrip = SlotRegistry<IdentityStripEntry>('identity.strip');

/// How tall the card a feature draws under the identity row is.
class IdentityCardSize {
  const IdentityCardSize({required this.height, this.title = true});

  final double height;

  /// False in the small profile sheet: no heading on the card.
  final bool title;
}

/// The card under the identity row : shown only when the feature has something for this user.
class IdentityCardEntry implements SlotEntry {
  const IdentityCardEntry({required this.id, required this.order, required this.builder, this.feature});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final Widget? Function(BuildContext context, IdentitySubject subject, IdentityCardSize size) builder;
}

final SlotRegistry<IdentityCardEntry> identityCards = SlotRegistry<IdentityCardEntry>('identity.card');

/// How the marks (a plate, rank pictures) are drawn: the row hands the height, a mark never stretches its picture to another one.
class IdentityMarkStyle {
  const IdentityMarkStyle({required this.height, required this.dense, required this.onPhoto});

  final double height;
  final bool dense;
  final bool onPhoto;
}

/// A mark a feature puts in the identity row right after the age/gender and the ID: the first mark (order 0), then the next ones (10, 11, 12).
/// [builder] returns the pictures (already laid out through `IdentityMarkBox`) or null/empty when this user has nothing.
class IdentityMarkEntry implements SlotEntry {
  const IdentityMarkEntry({required this.id, required this.order, required this.builder, this.feature});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final List<Widget>? Function(BuildContext context, IdentitySubject subject, IdentityMarkStyle style) builder;

  /// A mark ordered below this is a lead mark: the profile header draws it large on its own, not in the marks row.
  static const int leadBelow = 10;

  bool get isLead => order < leadBelow;
}

final SlotRegistry<IdentityMarkEntry> identityMarks = SlotRegistry<IdentityMarkEntry>('identity.mark');

/// The tags the user has switched on, in the order he set (a feature answers with exactly those). Each is drawn in a 28x28 box.
class IdentityTagEntry implements SlotEntry {
  const IdentityTagEntry({required this.id, required this.order, required this.builder, this.feature});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final List<Widget>? Function(BuildContext context, IdentitySubject subject) builder;
}

final SlotRegistry<IdentityTagEntry> identityTags = SlotRegistry<IdentityTagEntry>('identity.tag');
