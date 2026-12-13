import 'package:equatable/equatable.dart';
import 'package:general/src/features/agency/domain/entity/information_agency_entity.dart';

class AgencySearchEntity {
  final List<AgenciesEntity>? agencies;
  final List<AgencyMastersEntity>? agencyMasters;

  const AgencySearchEntity({
    this.agencies,
    this.agencyMasters,
  });


}


/// Identity is the id and ONLY the id.
///
/// The search list merges pages through `handlePaginationResponse`, which drops
/// repeats with a `Set`. Without value equality every object is unique by
/// reference, so the Set removed nothing and page 2 stacked the same rows on
/// top of page 1. Comparing every field would put the duplicates straight back:
/// the same agency legitimately arrives with a changed member count (or a
/// flipped join flag), and that would read as a different agency.
class AgencyMastersEntity extends Equatable {
  final int? id;
  final String? uid;
  final String? name;
  final String? image;
  final int? totalMember;
  final String? agencyId;
  final AgencyEntity? agency;

  const AgencyMastersEntity({
    this.id,
    this.uid,
    this.name,
    this.image,
    this.totalMember,
    this.agencyId,
    this.agency,
  });

  @override
  List<Object?> get props => [id];
}

/// Identity is the id and ONLY the id — see [AgencyMastersEntity].
///
/// `isJoinRequest` and `totalMembers` both change on this very screen (joining
/// an agency rewrites them in place via [copyWith]), so a field-wise equality
/// would treat the updated row as a brand-new agency and duplicate it.
class AgenciesEntity extends Equatable {
  final int? id;
  final String? name;
  final String? bio;
  final TheCountryEntity? country;
  final String? image;
  final String? agencyType;
  final int? totalMembers;
  final List<MemberEntity>? members;
  final AgencyOwnerEntity? owner;
  final List<StarEntity>? stars;
  final List<StarEntity>? admins;
  final bool? isJoinRequest;

  const AgenciesEntity({
    this.id,
    this.name,
    this.image,
    this.totalMembers,
    this.members,
    this.owner,
    this.agencyType,
    this.stars,
    this.admins,
    this.bio,
    this.country,
    this.isJoinRequest = false,
  });

  @override
  List<Object?> get props => [id];

  AgenciesEntity copyWith({
    int? id,
    String? name,
    String? bio,
    TheCountryEntity? country,
    String? image,
    String? agencyType,
    int? totalMembers,
    List<MemberEntity>? members,
    AgencyOwnerEntity? owner,
    List<StarEntity>? stars,
    List<StarEntity>? admins,
    bool? isJoinRequest,
  }) {
    return AgenciesEntity(
      id: id ?? this.id,
      name: name ?? this.name,
      bio: bio ?? this.bio,
      country: country ?? this.country,
      image: image ?? this.image,
      agencyType: agencyType ?? this.agencyType,
      totalMembers: totalMembers ?? this.totalMembers,
      members: members ?? this.members,
      owner: owner ?? this.owner,
      stars: stars ?? this.stars,
      admins: admins ?? this.admins,
      isJoinRequest: isJoinRequest ?? this.isJoinRequest,
    );
  }
}

class AgencyEntity {
  final int? id;
  final String? name;
  final String? image;
  final List<MemberEntity>? members;

  const AgencyEntity({
    this.id,
    this.name,
    this.image,
    this.members,
  });
}

class MemberEntity {
  final int? id;
  final String? uid;
  final String? name;
  final String? image;

  const MemberEntity({
    this.id,
    this.uid,
    this.name,
    this.image,
  });
}

class AgencyOwnerEntity {
  final int? id;
  final String? uid;
  final String? name;
  final String? image;
  final String? frame;
  final String? frameType;

  const AgencyOwnerEntity({
  this.id,
  this.uid,
  this.name,
  this.image,
  this.frame,
  this.frameType,
  });
}
