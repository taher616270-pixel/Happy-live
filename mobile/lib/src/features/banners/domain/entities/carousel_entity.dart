import 'package:equatable/equatable.dart';

class CarouselEntity extends Equatable {
  final int id;
  final String type;
  final String img;
  final String? url;
  final String? avatar;
  final String? cpAvatar2;
  final String? cpName;
  final String? cpName2;
  final String? eventType;

  const CarouselEntity({
    required this.id,
    required this.img,
    required this.type,
    this.url,
    this.avatar,
    this.cpAvatar2,
    this.cpName,
    this.cpName2,
    this.eventType,
  });

  @override
  List<Object?> get props => [
    id,
    img,
    type,
    url,
    avatar,
    eventType,
    cpName2,cpName,cpAvatar2
  ];
}
