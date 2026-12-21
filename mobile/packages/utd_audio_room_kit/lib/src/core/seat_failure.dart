import 'dart:math';

import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart' show AppLifecycleState;
// ignore: implementation_imports
import 'package:utd_stream_sdk/src/seats/seat_actions.dart' as seats;
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../controller/seat_error.dart';

/// Why a seat request failed, from the `DioException` the kit's HTTP client threw. The classification is the SDK's
/// (S-07): the engine's `code`, or the same code worked out from the message and the status for an engine that does
/// not send one. Kept as a function of `DioException` for callers that hold one.
UTDSeatError utdSeatErrorFromDio(DioException e) => sdk.utdStreamExceptionFromDio(e).seatError;

/// Whether repeating the same request (same `Idempotency-Key`) is worth it: no answer, or the engine's own "try
/// again" statuses; never a 4xx and never a 429. The rule is the SDK's.
bool utdSeatRetryable(DioException e) => seats.utdSeatRetryable(sdk.utdStreamExceptionFromDio(e));

/// A fresh random key for one seat action (32 hex characters). The SDK's.
String utdNewIdempotencyKey([Random? random]) => seats.utdNewIdempotencyKey(random);

/// The rule for raising a runtime-permission dialog (microphone, Bluetooth).
///
/// A permission dialog is an Activity of its own: raising one pauses the app.
/// While a room is still connecting that pause ran the whole media handshake
/// with the app in the background, and the room reported CONNECTED with no
/// audio in either direction for minutes (incident of 2026-09-22, measured on
/// a device). So a dialog waits for a connected room in the foreground.
///
/// [lifecycle] null means the binding has not reported one yet (first frame,
/// or a plain Dart test): not a reason to block.
bool utdMayPromptForPermission({
  required bool isConnected,
  AppLifecycleState? lifecycle,
}) =>
    isConnected && (lifecycle == null || lifecycle == AppLifecycleState.resumed);
