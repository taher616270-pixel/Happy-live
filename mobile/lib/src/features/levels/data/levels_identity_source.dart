import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/data/levels_repository.dart';

/// The wealth, charm and charge picture of each user of the visible identity rows, in one call (`GET levels/identity`). A user the server does not
/// answer is left out (his row draws no level pictures).
Future<Map<String, Map<String, Object?>>> loadLevelPictures(List<String> userIds) => di<LevelsRepository>().levelPictures(userIds);
