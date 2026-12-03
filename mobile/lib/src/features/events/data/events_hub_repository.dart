import 'package:general/src/core/index.dart';
import 'package:general/src/features/events/data/event_hub_item.dart';
import 'package:general/src/features/events/events_end_points.dart';

/// Where the events tab reads its cards from.
abstract class EventsHubRepository {
  ResultFuture<List<EventHubItem>> fetch();
}

/// `GET /api/events`. A card the server sent in a shape the app cannot read is left out; the rest are shown.
class EventsHubRepositoryImp implements EventsHubRepository {
  EventsHubRepositoryImp(this._dio);

  final DioFactory _dio;

  @override
  ResultFuture<List<EventHubItem>> fetch() => execute(() async {
        final response = await _dio.get(EventsEndPoints.hub);
        final data = (response.data as Map<String, dynamic>)['data'];
        if (data is! List) return const <EventHubItem>[];
        return [
          for (final json in data)
            if (EventHubItem.tryParse(json) case final item?) item,
        ];
      });
}
