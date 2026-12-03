import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/model/top_rank_images_model.dart';
import 'package:general/src/features/ranking/domain/use_cases/fetch_top_user_image_rank_uc.dart';

/// The place `ranking.top`: the pictures of the first three of the wealth (the senders) and games boards, read from the existing `ranking/top_user_ranking` answer.
/// A failed read throws, so the reader leaves its squares empty.
Future<Map<String, List<String>>> Function() rankingTopReader(FetchTopUserImageRankUc Function() uc) => () async {
  final result = await uc().call();
  final TopRankImagesModel? data = result.fold((_) => null, (response) => response.data);
  if (data == null) throw StateError('ranking.top: no answer');
  List<String> first3(Iterable<String?> urls) => [for (final u in urls) if (u != null && u.isNotEmpty) u].take(3).toList();
  return {'wealth': first3(data.sender), 'games': first3(data.topGamers.map((g) => g.image))};
};
