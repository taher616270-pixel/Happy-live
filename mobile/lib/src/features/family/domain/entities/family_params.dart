import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/domain/entities/family_member_entity.dart';
import 'package:general/src/features/family/domain/entities/show_family_entity.dart';

/// Route arguments of the family screens.

class CreateFamilyParam extends Equatable {
  final ShowFamilyEntity? data;
  final ValueNotifier? createFamilyButton;

  const CreateFamilyParam({
    this.data,
    this.createFamilyButton,
    Key? key,
  });

  @override
  List<Object?> get props => [
        createFamilyButton,
        data,
      ];
}

class MemberFamilyParam extends Equatable {
  final MemberFamilyEntity? owner;
  final int? familyId;

  const MemberFamilyParam({this.owner, this.familyId});

  @override
  List<Object?> get props => [owner, familyId];
}

/// What the create / edit / member-list calls send (id, name, bio, page, image).
/// Was in `core/base/parameters.dart`.
class FamilyParameter extends Equatable {
  final String? id;
  final String? name;
  final String? bio;
  final String? page;
  final String? imageUrl;
  final File? image;

  const FamilyParameter({
    this.name,
    this.bio,
    this.image,
    this.page,
    this.id,
    this.imageUrl,
  });

  @override
  List<Object?> get props => [id, name, bio, image, page, imageUrl];
}

class ChangeFamilyUserTypeParameter extends Equatable {
  final String? userId;
  final String? familyId;
  final String? type;

  const ChangeFamilyUserTypeParameter({
    this.userId,
    this.familyId,
    this.type,
  });

  @override
  List<Object?> get props => [userId, familyId, type];
}

class FamilyTakeActionReq extends Equatable {
  final String reqId;
  final String userId;
  final String status;

  const FamilyTakeActionReq(
      {required this.status, required this.reqId, required this.userId});

  @override
  List<Object?> get props => [reqId, userId, status];
}
