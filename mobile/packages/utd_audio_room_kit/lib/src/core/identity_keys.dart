// Audio kit only: the attribute keys a participant's own `_cosmetic_update` may not change. Kept out of the files the two room
// kits share byte-for-byte (test/shared_files_manifest.txt).

/// True for an attribute key that says WHO a participant is (his picture or his name): the token decides those, a participant's own
/// frame cannot. Compared without case and without `_`/`-`, so `avatar_url`, `avatarUrl` and `Avatar-Url` are one key.
bool cosmeticUpdateIsIdentityKey(String key) {
  final k = key.toLowerCase().replaceAll(RegExp(r'[_\-\s]'), '');
  return const {
    'avatar', 'avatarurl', 'avatarimage', 'name', 'displayname', 'username', 'nickname', 'nick',
    'image', 'imageurl', 'picture', 'photo', 'photourl', 'profileimage', 'profilepicture',
  }.contains(k);
}
