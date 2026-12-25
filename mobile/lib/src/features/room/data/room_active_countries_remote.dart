import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_end_points.dart';

/// One country that has an open voice room now: the values the rooms home draws (its flag, its Arabic name, how many rooms).
class ActiveCountry {
  const ActiveCountry({required this.id, required this.name, this.iso, this.flag, this.rooms = 0});

  final int id;
  final String name;
  final String? iso;
  final String? flag;
  final int rooms;

  /// The countries of the answer's `data`, in the server's order, without a row that has no id or no name and without an excluded region
  /// (the server leaves it out and the reader does too, through the app's one filter, so an old answer cannot bring it back).
  static List<ActiveCountry> listFrom(Object? data) {
    if (data is! List) return const [];
    final out = <ActiveCountry>[];
    for (final row in data) {
      if (row is! Map) continue;
      final id = row['country_id'] is int ? row['country_id'] as int : int.tryParse('${row['country_id'] ?? row['id'] ?? ''}');
      final name = '${row['name'] ?? ''}';
      final iso = row['iso']?.toString();
      if (id == null || name.isEmpty || isExcludedRegion(iso: iso, name: name)) continue;
      out.add(ActiveCountry(id: id, name: name, iso: iso, flag: row['flag']?.toString(), rooms: int.tryParse('${row['active_rooms'] ?? row['rooms_count'] ?? 0}') ?? 0));
    }
    return out;
  }
}

/// `GET room-countries?with_rooms=1`: the countries with an open room now. The network is handed in, so a test can see the path.
class RoomActiveCountriesApi {
  RoomActiveCountriesApi([ApiClient? api]) : _api = api ?? ApiClient();

  final ApiClient _api;

  Future<List<ActiveCountry>> fetch() async {
    final result = await _api.get(RoomEndPoints.activeCountries);
    return result.fold((failure) => throw failure, (response) {
      final body = response.data;
      return ActiveCountry.listFrom(body is Map ? body['data'] : null);
    });
  }
}
