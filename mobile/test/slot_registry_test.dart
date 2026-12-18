import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// The one mechanism every "a feature puts something in a base place" slot
/// shares: ordered, gated by the server's feature table, never doubled, and
/// empty when nothing registered (a base without that feature).
class _Entry implements SlotEntry {
  const _Entry(this.id, this.order, [this.feature]);

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
}

void main() {
  late SlotRegistry<_Entry> reg;

  setUp(() => reg = SlotRegistry<_Entry>('test.place'));
  tearDown(AppFeatures.reset);

  test('entries come back ordered by order, then id', () {
    reg
      ..register(const _Entry('c', 20))
      ..register(const _Entry('b', 10))
      ..register(const _Entry('a', 10));
    expect(reg.visible().map((e) => e.id), ['a', 'b', 'c']);
  });

  test('a closed feature hides its entries, others stay', () {
    reg
      ..register(const _Entry('feature_x', 10, 'feature_x'))
      ..register(const _Entry('base', 20));
    AppFeatures.applyFromJson({'feature_x': {'enabled': false}});
    expect(reg.visible().map((e) => e.id), ['base']);
    AppFeatures.applyFromJson(null);
    expect(reg.visible().map((e) => e.id), ['feature_x', 'base']);
  });

}
