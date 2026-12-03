import 'package:flutter/material.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/levels/data/level_model.dart';
import 'package:general/src/core/widgets/identity/identity_directory.dart';
import 'package:general/src/core/widgets/identity/identity_mark_box.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:general/src/features/levels/data/levels_identity_source.dart';

/// Where the user's levels object lives in the extras of the user answer.
const String levelsExtrasKey = 'level';

/// The user's levels object as the levels screens read it, null when absent.
LevelModel? levelOf(UserExtras? extras) {
  final object = extras?.object(levelsExtrasKey);
  return object == null ? null : LevelModel.fromJson(object);
}

/// Fills the profile's `profile.tiers` place: `read` turns the user's extras into plain values
/// (`senderPlate`, `receiverPlate`: picture URLs). Without this feature the profile draws no plates.
void registerLevelsReading() {
  Places.register(
    'profile.tiers',
    PlaceEntry(
      id: 'levels',
      feature: 'levels',
      data: {
        'read': (UserExtras extras) {
          final level = levelOf(extras);
          if (level == null) return null;
          return <String, Object?>{
            'senderPlate': level.senderImage ?? '',
            'receiverPlate': level.receiverImage ?? '',
          };
        },
      },
    ),
  );
}

/// The user's own (sender) level number from the extras; 0 when the answer does not carry it.
int levelNumberOf(UserExtras? extras) => levelOf(extras)?.senderLevel ?? 0;

/// The shape (width / height) a level plate has when the server does not say: the plates the feature ships are 228x73.
const double levelPictureAspect = 228 / 73;

/// One level picture of the identity row and the shape the server measured for it.
class LevelPicture {
  const LevelPicture(this.url, this.aspect);

  final String url;
  final double aspect;

  @override
  bool operator ==(Object other) => other is LevelPicture && other.url == url && other.aspect == aspect;

  @override
  int get hashCode => Object.hash(url, aspect);

  @override
  String toString() => 'LevelPicture($url, $aspect)';
}

/// The three level pictures of one user, in the order of the row: wealth (sender), charm (receiver), charge. They come from the one batched read of
/// the visible rows ([levelsIdentityDataSource]) or, before it lands, from the `level` object of the user's own answer (the two pictures it has;
/// it carries no shape, so [levelPictureAspect]). A ladder with no picture is left out.
List<LevelPicture> levelPicturesOf(IdentitySubject subject) {
  final loaded = subject.loaded['levels'];
  final level = levelOf(subject.extras);

  LevelPicture? pick(String ladder, String? own) {
    final value = loaded?['${ladder}_img'];
    final url = (value is String && value.trim().isNotEmpty ? value : (own ?? '')).trim();
    if (url.isEmpty) return null;
    final shape = loaded?['${ladder}_aspect'];
    return LevelPicture(url, shape is num && shape.isFinite && shape > 0 ? shape.toDouble() : levelPictureAspect);
  }

  return [
    pick('sender', level?.senderImage),
    pick('receiver', level?.receiverImage),
    pick('charge', null),
  ].whereType<LevelPicture>().toList();
}

/// One level picture in a box of its own shape. A picture that cannot be loaded takes its box with it (no empty place in the row).
class LevelPlate extends StatefulWidget {
  const LevelPlate({super.key, required this.picture, required this.height});

  final LevelPicture picture;
  final double height;

  @override
  State<LevelPlate> createState() => _LevelPlateState();
}

class _LevelPlateState extends State<LevelPlate> {
  bool _failed = false;

  @override
  void didUpdateWidget(LevelPlate old) {
    super.didUpdateWidget(old);
    if (old.picture.url != widget.picture.url) _failed = false;
  }

  @override
  Widget build(BuildContext context) {
    if (_failed) return const SizedBox.shrink();
    final shape = widget.picture.aspect;
    return IdentityMarkBox(
      height: widget.height,
      aspect: shape,
      child: ImageViewWidget(
        url: widget.picture.url,
        width: widget.height * shape,
        height: widget.height,
        boxFit: BoxFit.contain,
        hideStates: true,
        detectError: () {
          if (mounted && !_failed) setState(() => _failed = true);
        },
      ),
    );
  }
}

/// The three level pictures of the identity row (after the VIP mark, which is order 0): each in a box of its own shape, the picture is the level.
final IdentityMarkEntry levelMarksEntry = IdentityMarkEntry(
  id: 'levels',
  order: 10,
  feature: 'levels',
  builder: (context, subject, style) {
    final pictures = levelPicturesOf(subject);
    if (pictures.isEmpty) return null;
    return [for (final picture in pictures) LevelPlate(picture: picture, height: style.height)];
  },
);

/// The one read of the levels' pictures for the rows on screen (`GET levels/identity`, 50 users at most).
final IdentityDataSource levelsIdentityDataSource = IdentityDataSource(
  id: 'levels',
  order: 10,
  feature: 'levels',
  maxBatch: 50,
  load: (ids) => loadLevelPictures(ids),
);
