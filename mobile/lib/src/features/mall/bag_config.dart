import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/utils/methods.dart';

/// The store's product kinds, in the order and with the open/stopped flag the panel set (app-check `mall_types`). Empty = an old
/// server that never sends it: the store keeps its built-in tab list.
List<({int type, int order, bool enabled})> storeTypeRows = const [];

/// The inventory registers for `mall_types`: the base never reads the key.
void listenStoreTypes() => PayloadKeys.listen('mall_types', (raw) => storeTypeRows = storeTypesFromJson(raw));

/// Reads the panel's store product kinds (app-check `mall_types`): a list of
/// `{type, order, enabled}`. Rows that are not that shape are dropped, and a
/// missing or malformed list is empty, which leaves the store's built-in tabs.
List<({int type, int order, bool enabled})> storeTypesFromJson(dynamic raw) {
  if (raw is! List) return const [];
  final out = <({int type, int order, bool enabled})>[];
  for (final row in raw) {
    if (row is! Map) continue;
    final type = int.tryParse('${row['type']}');
    if (type == null) continue;
    out.add((
      type: type,
      order: int.tryParse('${row['order']}') ?? 0,
      enabled: parseValue<bool>(row['enabled'], true),
    ));
  }
  return out;
}
