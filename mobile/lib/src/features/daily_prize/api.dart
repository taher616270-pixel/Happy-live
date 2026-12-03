library daily_prize_api;

import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/internal_slot.dart';

/// Buttons under the claim button of the daily login window. The window draws whatever its add-ons put here, in order, and nothing when
/// no add-on is installed; each entry opens its own screen. Entry id: the add-on's own word.
final dailyPrizeActionSlot = InternalSlotPlace<WidgetBuilder>(
  'daily_prize.action',
  parent: 'daily_prize',
);
