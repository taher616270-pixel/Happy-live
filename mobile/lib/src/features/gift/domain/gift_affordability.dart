/// Why a gift send is not allowed to leave the sheet.
enum GiftSendRefusal {
  /// Nobody is selected. The backend answers `toUid required` and charges
  /// nothing, so this costs no money — but it costs the sender a raw
  /// validation error instead of being told to pick somebody.
  noRecipient,

  /// The sender cannot pay for the send as priced below.
  insufficientCoins,
}

/// May this send leave the sheet? `null` means yes.
///
/// This exists because the check it replaces was written as one expression,
///
/// ```dart
/// if (unitPrice * pickedCount * recipientIds.length > myCoins && !isBag)
/// ```
///
/// and that expression is not a guard when nothing is selected: an empty
/// recipient list makes the left side zero, `0 > myCoins` is false for any
/// balance, and the send goes out. The "no recipient" case has to be refused
/// on its own before the cost is priced at all — a cost of zero is never
/// evidence that a send is affordable.
///
/// [totalUnits] is the units EACH recipient receives: the count picked in the
/// sheet already multiplied by the combo counter, which is exactly the `num`
/// that goes on the wire. The backend prices the send as
/// `price × num × recipients` (`GiftLogService::sendGift`), so this multiplies
/// the same three numbers — the old check left the combo multiplier out and
/// under-priced every combo send by the size of the combo.
///
/// The backend is still the only thing that decides: it re-checks the balance
/// inside a conditional `di >= total` UPDATE (`GiftPayment::charge`), so
/// nothing here can leak coins and nothing here may be trusted in its place.
/// This is the sheet telling the sender why, before the round trip.
GiftSendRefusal? refuseGiftSend({
  required int unitPrice,
  required int totalUnits,
  required int recipientCount,
  required int myCoins,
  required bool isBag,
}) {
  if (recipientCount <= 0) return GiftSendRefusal.noRecipient;

  // A bag send spends inventory the sender already owns; the coin balance has
  // nothing to say about it.
  if (isBag) return null;

  if (unitPrice * totalUnits * recipientCount > myCoins) {
    return GiftSendRefusal.insufficientCoins;
  }

  return null;
}

/// Should the Send button look disabled? A download in flight blocks the tap
/// outright; no recipient only dims it, because the tap still answers with the
/// "pick a recipient" toast instead of doing nothing.
bool giftSendLooksDisabled({
  required bool isDownloading,
  required int recipientCount,
}) =>
    isDownloading || recipientCount <= 0;
