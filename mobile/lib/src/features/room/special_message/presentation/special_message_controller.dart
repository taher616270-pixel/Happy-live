import 'dart:async';
import 'dart:collection';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/core/model/user_profile_model.dart';
import 'package:general/src/core/user_data/user_data_repository.dart';

class SpecialMessageController {
  // ====== Singleton Pattern ======
  SpecialMessageController._internal();
  static final SpecialMessageController _instance =
      SpecialMessageController._internal();
  factory SpecialMessageController() => _instance;

  // ====== Variables ======
  UserModel? senderData;
  Map<String, Object?>? roomData;
  int senderId = -1;
  String message = '';
  ValueNotifier<bool> isShowing = ValueNotifier<bool>(false);
  ValueNotifier<bool> isEnabled = ValueNotifier<bool>(false);

  /// Why a send was refused (the server's message), for whoever hosts the listener.
  final StreamController<String> rejections = StreamController<String>.broadcast();

  final Queue<_MessageData> _queue = Queue<_MessageData>();
  bool _isShowing = false;
  Timer? _autoCloseTimer;

  // ====== Public Methods ======
  Future<void> show({
    required int senderId,
    required String message,
    required Map<String, Object?>? room,
    String? senderName,
    String? senderImage,
  }) async {
    _queue.add(
      _MessageData(
        senderId: senderId,
        message: message,
        room: room,
        senderName: senderName,
        senderImage: senderImage,
      ),
    );

    if (_isShowing) {
      _forceCloseCurrent();
    } else {
      _showNext();
    }
  }

  void close() {
    _autoCloseTimer?.cancel();
    isShowing.value = false;
    _isShowing = false;

    if (_queue.isNotEmpty) {
      Future.delayed(const Duration(milliseconds: 500), _showNext);
    }
  }

  // ====== Private Methods ======
  void _forceCloseCurrent() {
    _autoCloseTimer?.cancel();
    isShowing.value = false;
    _isShowing = false;

    _showNext();
  }

  void _showNext() async {
    if (_queue.isEmpty) {
      _isShowing = false;
      return;
    }

    _isShowing = true;
    final data = _queue.removeFirst();

    // A failed sender lookup must never drop the banner (or leave _isShowing
    // stuck true, which would block every later banner) — fall back to the
    // payload's sender id and show anyway.
    final carried = data.senderName;
    if (carried != null && carried.isNotEmpty) {
      senderData = UserModel(
        id: data.senderId,
        name: carried,
        profile: UserProfileModel(image: data.senderImage ?? ''),
      );
    } else {
      try {
        final response = await di<UserDataRepository>().getUserData(
          params: GetUserDataParameter(
            userId: data.senderId.toString(),
          ),
        );
        senderData = response.fold((failure) => throw failure, (r) => r.data);
      } catch (_) {
        senderData = UserModel(id: data.senderId);
      }
    }
    roomData = data.room;
    message = data.message;
    senderId = data.senderId;

    isShowing.value = true;

    final duration = _queue.isEmpty
        ? const Duration(minutes: 5)
        : const Duration(seconds: 5);

    _autoCloseTimer?.cancel();
    _autoCloseTimer = Timer(duration, () {
      close();
    });
  }
}

class _MessageData {
  final int senderId;
  final String message;
  final Map<String, Object?>? room;
  final String? senderName;
  final String? senderImage;

  _MessageData({required this.senderId, required this.message, this.room, this.senderName, this.senderImage});
}
