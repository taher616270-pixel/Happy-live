import 'package:general/src/components/id_look/id_look_entity.dart';
import 'dart:io';

import 'package:equatable/equatable.dart';
import 'package:general/src/core/index.dart';

class UpdateAgencyParam extends Equatable {
  final String? agencyId;
  final String? bio;
  final File? image;
  final String? imagePath;
  final String? name;

  const UpdateAgencyParam({
    this.agencyId,
    this.imagePath,
    this.bio,
    this.image,
    this.name,
  });

  @override
  List<Object?> get props => [agencyId, imagePath, name, bio, image];
}

class AgencyHistoryParam extends Equatable {
  final String month;
  final String year;
  final String agencyId;
  final String? page;

  const AgencyHistoryParam({
    required this.month,
    required this.year,
    required this.agencyId,
    this.page,
  });

  @override
  List<Object?> get props => [month, year, page, agencyId];
}

class AgencyRequestsActionParam extends Equatable {
  final String id;
  final String? answer;
  final bool? action;

  const AgencyRequestsActionParam({required this.id, this.action, this.answer});

  @override
  List<Object?> get props => [id, action, answer];
}

class JoinAgencyParam extends Equatable {
  final String? agencyId, whatsAppNum;

  const JoinAgencyParam({
    this.agencyId,
    this.whatsAppNum,
  });

  @override
  List<Object?> get props => [
        agencyId,
        whatsAppNum,
      ];
}

class AgencySmallParam extends Equatable {
  final String? image, id, name, idImage, specialId;
  final ImageColorEntity? imageColorEntity;

  // final void Function() onPressed;

  const AgencySmallParam({
    required this.image,
    required this.id,
    required this.name,
    this.imageColorEntity,
    this.idImage,
    this.specialId,
    // required this.onPressed,
  });

  @override
  List<Object?> get props => [
        image, id, name, imageColorEntity, idImage, specialId
        //  onPressed
      ];
}

class SuccessTransferScreenParam extends Equatable {
  final String value;
  final bool isCoins;

  const SuccessTransferScreenParam({
    required this.value,
    this.isCoins = false,
  });

  @override
  List<Object?> get props => [value, isCoins];
}
