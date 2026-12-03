import 'package:equatable/equatable.dart';

class TopRankImagesEntity extends Equatable {
  final List<String> sender;
  final List<String> receiver;
  final List<TopGamersEntity> topGamers;

  const TopRankImagesEntity({
    required this.sender,
    required this.receiver,
    required this.topGamers,
  });

  @override
  List<Object?> get props => [sender, receiver, topGamers];
}

class TopGamersEntity extends Equatable {
  final String? image;

  const TopGamersEntity({this.image});

  @override
  List<Object?> get props => [image];
}
