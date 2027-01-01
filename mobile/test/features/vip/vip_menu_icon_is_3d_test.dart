import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/features/vip/vip_module.dart';
import 'package:get_it/get_it.dart';

/// The VIP menu entry draws the 3D icon `vip.webp` in every skin, square, with no tint.
void main() {
  tearDown(() async {
    profileMenuEntries.clear();
    await GetIt.instance.reset();
  });

  test('the menu entry and every skin builder show icons/vip.webp, square and untinted', () {
    VipModule().registerDependencies(GetIt.instance);
    final e = profileMenuEntries.visible().firstWhere((e) => e.id == vipMenuEntryId);
    final builders = <Widget Function(BuildContext)>[
      e.iconBuilder,
      ...e.iconBuilders.values,
    ];
    expect(builders.length, 3);
    for (final b in builders) {
      final w = b(_Ctx()) as ImageWidget;
      expect(w.image, 'lib/src/features/vip/assets/icons/vip.webp');
      expect(w.height, w.width);
      expect(w.color, isNull);
    }
  });
}

class _Ctx extends Fake implements BuildContext {}
