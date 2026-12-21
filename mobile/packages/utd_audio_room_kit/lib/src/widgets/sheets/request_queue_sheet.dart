import 'dart:async';

import 'package:flutter/material.dart';

import '../../controller/utd_room_controller.dart';
import '../../models/participant_model.dart';
import '../../models/seat_model.dart';
import '../../theme/utd_room_scope.dart';
import 'member_row.dart';
import 'utd_sheet.dart';

/// Default host/admin queue of pending speak requests, with approve / reject.
class UTDRequestQueueSheet {
  static Future<void> show(
    BuildContext context, {
    required UTDRoomController controller,
  }) {
    return showUTDRoomSheet<void>(
      context,
      builder: (_) => _RequestQueue(controller: controller),
    );
  }
}

class _RequestQueue extends StatefulWidget {
  final UTDRoomController controller;

  const _RequestQueue({required this.controller});

  @override
  State<_RequestQueue> createState() => _RequestQueueState();
}

class _RequestQueueState extends State<_RequestQueue> {
  /// Request ids with an approve/reject call in flight — guards against a second
  /// tap re-firing the action before the backend removes the request from the
  /// queue (which would otherwise double-approve / double-reject).
  final Set<int> _processing = {};

  /// Transient inline error (a snackbar would render behind this open sheet).
  String? _error;
  Timer? _errorTimer;

  @override
  void dispose() {
    _errorTimer?.cancel();
    super.dispose();
  }

  UTDParticipant _participant(String identity) {
    for (final p in widget.controller.participants) {
      if (p.id == identity) return p;
    }
    return UTDParticipant(id: identity, name: identity);
  }

  Future<void> _act(int requestId, Future<Object?> Function() op) async {
    if (_processing.contains(requestId)) return; // double-fire guard
    setState(() => _processing.add(requestId));
    Object? result;
    try {
      result = await op();
    } catch (_) {
      result = null;
    }
    if (!mounted) return;
    setState(() => _processing.remove(requestId));
    // approve returns a Map (null on failure); reject returns a bool.
    if (result == null || result == false) {
      _showError(UTDRoomScope.of(context).strings.actionFailed);
    }
  }

  void _showError(String message) {
    setState(() => _error = message);
    _errorTimer?.cancel();
    _errorTimer = Timer(const Duration(seconds: 3), () {
      if (mounted) setState(() => _error = null);
    });
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.of(context);
    final strings = scope.strings;
    final theme = scope.theme;

    return ConstrainedBox(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.6,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Text(strings.requestQueue,
                style: TextStyle(
                    color: theme.onSurface,
                    fontSize: 16,
                    fontWeight: FontWeight.w600)),
          ),
          if (_error != null) UTDSheetInlineError(_error!),
          Flexible(
            child: ValueListenableBuilder<List<SpeakerRequest>>(
              valueListenable: widget.controller.seatController.pendingRequests,
              builder: (context, requests, _) {
                if (requests.isEmpty) {
                  return Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(strings.noPendingRequests,
                        style: TextStyle(
                            color: theme.onSurface.withValues(alpha: 0.7))),
                  );
                }
                return ListView.builder(
                  shrinkWrap: true,
                  itemCount: requests.length,
                  itemBuilder: (context, i) {
                    final req = requests[i];
                    final busy = _processing.contains(req.id);
                    return UTDMemberRow(
                      participant: _participant(req.identity),
                      trailing: busy
                          ? const [
                              SizedBox(
                                width: 24,
                                height: 24,
                                child: Padding(
                                  padding: EdgeInsets.all(4),
                                  child:
                                      CircularProgressIndicator(strokeWidth: 2),
                                ),
                              ),
                            ]
                          : [
                              IconButton(
                                icon: Icon(Icons.check_circle,
                                    color: theme.seatRingSpeaking),
                                tooltip: strings.approve,
                                onPressed: () => _act(
                                    req.id,
                                    () => widget.controller
                                        .approveSpeakerRequest(req.id)),
                              ),
                              IconButton(
                                icon: Icon(Icons.cancel, color: theme.danger),
                                tooltip: strings.reject,
                                onPressed: () => _act(
                                    req.id,
                                    () => widget.controller
                                        .rejectSpeakerRequest(req.id)),
                              ),
                            ],
                    );
                  },
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}
