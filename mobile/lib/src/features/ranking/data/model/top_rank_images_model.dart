import 'package:general/src/features/ranking/domain/entities/top_rank_images_entity.dart';

import 'package:general/src/core/index.dart';

class TopRankImagesModel extends TopRankImagesEntity {
  const TopRankImagesModel({
    required super.sender,
    required super.receiver,
    required super.topGamers,
  });

  factory TopRankImagesModel.fromJson(Map<String, dynamic> json) {
    return TopRankImagesModel(
      sender: List<String>.from(
        json['sender'] is List ? json['sender'] as List : [],
      ),
      receiver: List<String>.from(
        json['receiver'] is List ? json['receiver'] as List : [],
      ),
      topGamers:
          parseValue<List<Map<String, dynamic>>>(
            json['top_gamer'],
            [],
          ).map((item) => TopGamerModel.fromJson(item)).toList(),
    );
  }
}

class TopGamerModel extends TopGamersEntity {
  const TopGamerModel({super.image});

  factory TopGamerModel.fromJson(Map<String, dynamic> json) {
    return TopGamerModel(
      image: parseValue<String>(
        json['user'] is Map<String, dynamic> ? json['user']['image'] : null,
        '',
      ),
    );
  }
}
