import 'package:general/src/features/gift/presentation/gift_sheet_frame.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_failure_toast.dart';
import 'dart:async';

import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/gift_overlays.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_bloc.dart';
import 'package:general/src/features/gift/presentation/gift.dart';

/// The gift box and animation layer for places that are not a place (a moment,
/// a reel): one recipient, one transport, the same send stack places use.
///
/// What the gift feature fills for them:
///   `gift.open`        action  args `context`, `target` ({userId, userName, userImage}; an empty userId lets the sender
///                      pick inside the box) and `transport` (the place's values, see [PlaceGiftTransport]);
///   `gift.refresh_bag` action  reloads the viewer's bag;
///   `gift.host`        place   builder args `child`, `onSent` (void Function(String message)?): the child with the send
///                      feedback and the animation layer on top;
///   `gift.listen`      place   builder args `child`, `onSent` (void Function(Map {message, wasBag})), `onFailed`
///                      (void Function(String)?): the child wrapped by a listener for sends, drawing nothing of its own.
/// A place that finds no `gift.open` entry draws no gift button.
class GiftSurfaceImpl {
  const GiftSurfaceImpl();

  /// Fills the places above. Registering again keeps the first entries (a container rebuild runs the module again).
  static void register() {
    const surface = GiftSurfaceImpl();
    Places.register(
        'gift.open',
        PlaceEntry(id: 'gift', data: {
          // what a place that draws an entry point (the chat's attach menu) writes next to it
          'label': () => GiftStrings.sendAGift.tr(),
          'call': (Map<String, Object?> args) async {
            final context = args['context'];
            if (context is BuildContext) {
              await surface.openSheet(
                context,
                target: Map<String, Object?>.from(args['target'] as Map),
                transport: Map<String, Object?>.from(args['transport'] as Map),
              );
            }
            return <String, Object?>{};
          },
        }));
    Places.register(
        'gift.refresh_bag',
        PlaceEntry(id: 'gift', data: {
          'call': (Map<String, Object?> args) async {
            await surface.refreshBag();
            return <String, Object?>{};
          },
        }));
    Places.register(
        'gift.host',
        PlaceEntry(id: 'gift', data: {
          'builder': (BuildContext context, Map<String, Object?> args) => surface.host(
                child: args['child'] as Widget,
                onSent: args['onSent'] as void Function(String)?,
              ),
        }));
    Places.register(
        'gift.listen',
        PlaceEntry(id: 'gift', data: {
          'builder': (BuildContext context, Map<String, Object?> args) => surface.listenSends(
                child: args['child'] as Widget,
                onSent: args['onSent'] as void Function(Map<String, Object?>),
                onFailed: args['onFailed'] as void Function(String)?,
              ),
        }));
  }

  /// Asks for the bag again and waits until the answer is in (or failed). Never
  /// throws, and gives up waiting after [_bagWait] so a closed bloc cannot hang
  /// the caller.
  Future<void> refreshBag() async {
    final done = Completer<void>();
    di<FetchGiftBloc>().add(FetchBagGiftEvent(done: done));
    await done.future.timeout(_bagWait, onTimeout: () {});
  }

  static const Duration _bagWait = Duration(seconds: 20);

  Widget host({required Widget child, void Function(String message)? onSent}) {
    return Stack(
      children: [
        child,
        BlocConsumer<GiftSendBloc, GiftSendState>(
          bloc: di<GiftSendBloc>(),
          listenWhen: (prev, curr) => prev != curr,
          listener: (context, state) {
            if (state is GiftSendFailure) {
              showGiftSendFailure(context, state);
            } else if (state is GiftSendSuccess) {
              onSent?.call(state.message);
            }
          },
          buildWhen: (prev, curr) => prev != curr,
          builder: (context, state) =>
              state is GiftSendSuccess ? const GiftDisplayStack() : const SizedBox(),
        ),
      ],
    );
  }

  Widget listenSends({
    required Widget child,
    required void Function(Map<String, Object?> event) onSent,
    void Function(String error)? onFailed,
  }) {
    return BlocListener<GiftSendBloc, GiftSendState>(
      bloc: di<GiftSendBloc>(),
      listenWhen: (prev, curr) => prev != curr,
      listener: (context, state) {
        if (state is GiftSendSuccess) {
          onSent({'message': state.message, 'wasBag': state.wasBag});
        } else if (state is GiftSendFailure) {
          onFailed?.call(state.error);
        }
      },
      child: child,
    );
  }

  Future<void> openSheet(
    BuildContext context, {
    required Map<String, Object?> target,
    required Map<String, Object?> transport,
  }) {
    return showGiftSheet<void>(context, buildSheet(target: target, transport: PlaceGiftTransport(transport)));
  }

  /// The gift box for [target] sending through [transport]. A target without a
  /// user id (`{'userId': ''}`) is a place that lets the sender pick
  /// the recipients inside the box, as a place without seats does.
  GiftScreen buildSheet({
    required Map<String, Object?> target,
    required GiftTransport transport,
  }) {
    final userId = '${target['userId'] ?? ''}';
    final single = userId.isNotEmpty;
    return GiftScreen(
      userId: single ? userId : null,
      myDataModel: MyDataModel.getInstance(),
      userImage: single ? target['userImage'] as String? : null,
      userName: single ? target['userName'] as String? : null,
      isSingleUser: single,
      transport: transport,
    );
  }
}
