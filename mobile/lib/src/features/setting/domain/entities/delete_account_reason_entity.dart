import 'package:equatable/equatable.dart';

/// One reason a user can pick when deleting their account. The list is curated
/// in the admin panel, so it changes without an app release.
class DeleteAccountReasonEntity extends Equatable {
  final int id;
  final String title;

  const DeleteAccountReasonEntity({required this.id, required this.title});

  @override
  List<Object?> get props => [id, title];
}
