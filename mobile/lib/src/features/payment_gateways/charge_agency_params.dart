import 'dart:io';

import 'package:equatable/equatable.dart';

class FetchChargeAgencyDetailsParam extends Equatable {
  String page;
  String type;

  FetchChargeAgencyDetailsParam({
    required this.type,
    required this.page,
  });

  @override
  List<Object?> get props => [type, page];
}

class UpdateChargeAgencyParam extends Equatable {
  final String? phone;
  final String? name;
  final int? appOwnerId;
  final int? agencyId;
  final File? image;

  const UpdateChargeAgencyParam(
      {this.image,
      this.appOwnerId,
      this.agencyId,
      this.name,
      this.phone});

  @override
  List<Object?> get props =>
      [appOwnerId, agencyId, name, phone];
}

class FetchShippingAgentsFullDataModelParam extends Equatable {
  final int page;

  const FetchShippingAgentsFullDataModelParam({
    this.page = 1,
  });

  @override
  List<Object?> get props => [page];
}

class CoinsScreenParam extends Equatable {
  final bool stopTransferButton;
  final bool isFromCoinsScreen;

  const CoinsScreenParam({
    required this.stopTransferButton,
    required this.isFromCoinsScreen,
  });

  @override
  List<Object?> get props => [stopTransferButton, isFromCoinsScreen];
}
