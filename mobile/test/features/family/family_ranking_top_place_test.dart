import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/data/model/family_rank_model.dart';
import 'package:general/src/features/family/domain/repository/base_family_repository.dart';
import 'package:general/src/features/family/domain/use_case/get_family_ranking_use_case.dart';
import 'package:general/src/features/family/family_module.dart';

/// The families' ranking place offers the first three families of today to a card that points at the page, through
/// the place the family module REALLY registers: `Places.read` answers null, without a word, when the type of what is
/// under `top` is not the one the reader asks for, so the test reads it with the reader's own type.
class _Repo implements BaseFamilyRepository {
  _Repo(this.answer);

  final Object answer;
  String? asked;

  @override
  ResultFuture<BaseResponse<List<FamilyRankModel>>> fetchFamilyRanking(String period) async {
    asked = period;
    final a = answer;
    if (a is List<FamilyRankModel>) return Right(BaseResponse(success: true, message: '', data: a));
    return const Left(NetworkExceptions());
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

FamilyRankModel _family(int id) => FamilyRankModel.fromJson({'id': id, 'name': 'F$id', 'introduce': '', 'image': 'u$id', 'rank': id, 'is_me': false, 'country': null, 'level': ''});

Future<List<Map<String, Object?>>> Function()? _topWith(Object answer, _Repo Function(_Repo) seen) {
  Places.clear();
  final di = GetIt.asNewInstance();
  FamilyModule().registerDependencies(di);
  final repo = _Repo(answer);
  seen(repo);
  di.unregister<GetFamilyRankingUC>();
  di.registerSingleton<GetFamilyRankingUC>(GetFamilyRankingUC(baseFamilyRepository: repo));
  return Places.read<Future<List<Map<String, Object?>>> Function()>('family.ranking', 'top');
}

void main() {
  tearDown(Places.clear);

  test('the real place answers the reader\'s own type, takes today, and gives the first three families as id, name and image', () async {
    late _Repo repo;
    final top = _topWith([for (var i = 1; i <= 5; i++) _family(i)], (r) => repo = r);
    expect(top, isNotNull, reason: 'Places.read gives null when the type under `top` is not the reader\'s');
    final list = await top!();
    expect(repo.asked, 'today');
    expect(list, hasLength(3));
    expect(list.first, {'id': 1, 'name': 'F1', 'image': 'u1'});
    expect(list.last['id'], 3);
  });

  test('a load that fails gives an empty list, not an error', () async {
    final top = _topWith('fails', (r) => r);
    expect(top, isNotNull);
    expect(await top!(), isEmpty);
  });
}
