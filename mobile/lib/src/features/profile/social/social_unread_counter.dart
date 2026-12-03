import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';

/// The per-user unread counters the server keeps, by the key it sends each one under.
class UnreadCounterEntity extends Equatable {
  final Map<String, int> counts;

  const UnreadCounterEntity({this.counts = const {}});

  int count(String key) => counts[key] ?? 0;

  UnreadCounterEntity withCount(String key, int value) =>
      copyWith(counts: {...counts, key: value});

  UnreadCounterEntity copyWith({Map<String, int>? counts}) =>
      UnreadCounterEntity(counts: counts ?? this.counts);

  @override
  List<Object?> get props => [counts];
}

class UnreadCounterModel extends UnreadCounterEntity {
  const UnreadCounterModel({super.counts});

  @override
  UnreadCounterModel copyWith({Map<String, int>? counts}) =>
      UnreadCounterModel(counts: counts ?? this.counts);

  factory UnreadCounterModel.fromJson(Map<String, dynamic> json) {
    return UnreadCounterModel(
      counts: {
        for (final e in json.entries)
          if (e.value is num || int.tryParse('${e.value}') != null)
            e.key: parseValue<int>(e.value, 0),
      },
    );
  }
}

/// The signed-in user's counters, kept by the base under the server's `unread_counter` key.
final unreadCounterField = UserField<UnreadCounterEntity>.map('unread_counter', UnreadCounterModel.fromJson);
