import 'package:general/src/features/mall/mall.dart';

/// The buy button's gate: something is selected, it has an id, and no other
/// user holds it (#738).
bool canBuy(MallEntity? selected) =>
    selected != null && !selected.isHeld && (selected.id ?? '').isNotEmpty;

/// The send button's gate: a held item cannot be gifted either.
bool canSend(MallEntity? selected) => !(selected?.isHeld ?? false);
