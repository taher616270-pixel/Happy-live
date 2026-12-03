import 'package:equatable/equatable.dart';

/// One entry in `my-accounts`'/`add-account`'s `other` list — an account
/// linked to this device that the current user can switch into.
class LinkedAccountEntity extends Equatable {
  final int id;
  final String image;
  final String name;
  final String uid;

  /// The link's key — required by `switch-account`. Empty when this account
  /// somehow has no `UserAccount` link row yet (should not happen once it
  /// shows up in `other`, but the backend can return it null).
  final String key;

  /// False only for the caller's own account (never true in `other` — the
  /// backend already filters the current user out of this list).
  final bool canSwitch;

  const LinkedAccountEntity({
    required this.id,
    required this.image,
    required this.name,
    required this.uid,
    required this.key,
    required this.canSwitch,
  });

  @override
  List<Object?> get props => [id, image, name, uid, key, canSwitch];
}

/// The caller's own account, as returned alongside `other` by both
/// `my-accounts` and `add-account`.
class CurrentAccountEntity extends Equatable {
  final String image;
  final String name;
  final String key;

  const CurrentAccountEntity({
    required this.image,
    required this.name,
    required this.key,
  });

  @override
  List<Object?> get props => [image, name, key];
}

class MyAccountsEntity extends Equatable {
  final CurrentAccountEntity current;
  final List<LinkedAccountEntity> other;

  const MyAccountsEntity({required this.current, required this.other});

  @override
  List<Object?> get props => [current, other];
}
