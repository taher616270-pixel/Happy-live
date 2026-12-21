// Why a seat mutation did not do what was asked: the SDK's reason codes (S-07).
//
// `UTDSeatController.lastSeatError` publishes one of these. The first six (`connecting`, `not_connected`,
// `conflict`, `timeout`, `engine_busy`, `permissions_pending`) are the kit's classic ones; the rest are the
// engine's own `code` (`seat_taken`, `seat_locked`, `seat_reserved`, `request_not_approved`, ...), which the kit now
// reads too. A refusal the kit used to report with no code (banned, locked, role not allowed) now carries its code.
// `takeSeat` / `moveSeat` still return `Future<bool>` exactly as before.
export 'package:utd_stream_sdk/utd_stream_sdk.dart' show UTDSeatError, UTDSeatErrorCode;
