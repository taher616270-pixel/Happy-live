import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// Who the identity block of a profile (the big one, the "Me" header) draws: every value is on the user already, so the block asks for nothing more.
/// The gender is the one the server keeps on the user (top level); the one on the profile card only when it names it. Nothing known = no age/gender chip.
/// [ignoreHiddenFlag] is the big profile's rule: a hidden country is still shown there.
IdentitySubject profileIdentitySubject(UserEntity? user, {bool ignoreHiddenFlag = false}) {
  final country = user?.extras.object('country') ?? const <String, dynamic>{};
  final hidden = !ignoreHiddenFlag && parseValue<bool>(user?.extras.raw('country_hidden'), false);
  return IdentitySubject(
    userId: (user?.id ?? 0) == 0 ? null : '${user!.id}',
    name: user?.name,
    image: user?.profile?.image,
    publicId: user?.shownId ?? '',
    extras: user?.extras ?? UserExtras.none,
    flagIso: country['iso']?.toString(),
    flagImage: country['flag']?.toString(),
    flagHidden: hidden,
    age: user?.profile?.age,
    gender: user?.profile?.gender ?? int.tryParse('${user?.extras.values['gender'] ?? ''}'),
  );
}
