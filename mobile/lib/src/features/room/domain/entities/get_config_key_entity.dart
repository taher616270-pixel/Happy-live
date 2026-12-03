import 'package:equatable/equatable.dart';

class GetConfigKeyEntity extends Equatable {
  final String? specialMessage;
  final int? wapelNum;
  final int? userCoin;
  final String? userCoinString;
  final String? familyPrice;

  const GetConfigKeyEntity({
    this.specialMessage,
    this.wapelNum,
    this.userCoin,
    this.userCoinString,
    this.familyPrice,
  });

  @override
  List<Object?> get props => [specialMessage, wapelNum, userCoin, userCoinString, familyPrice];
}
