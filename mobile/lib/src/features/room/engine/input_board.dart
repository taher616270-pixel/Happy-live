// Flutter imports:
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/message_input.dart';

/// The in-room chat input hosted in a dismissible, transparent modal route.
///
/// Shared by the audio room (`AudioInRoomMessageInputBoard`) and the live room
/// (`LiveInRoomMessageInputBoard`), each binding its own chat channel. See [InRoomMessageInput] for the injected bindings.
/// @nodoc
class InRoomMessageInputBoard extends ModalRoute<String> {
  InRoomMessageInputBoard({
    this.mention,
    this.rootNavigator = false,
    required this.roomIdResolver,
    required this.messageSender,
    required this.chatBannedResolver,
    required this.participantIds,
  }) : super();

  final String? mention;
  final bool rootNavigator;
  final String Function() roomIdResolver;
  final void Function(String message, Map<String, dynamic> userData)
      messageSender;

  /// Resolves the kit controller's `chatBanned` when the board opens (null when
  /// there is no controller yet).
  final ValueListenable<bool>? Function() chatBannedResolver;

  /// The ids of the people in the room now, for the @mention sheet.
  final Stream<List<int>> Function() participantIds;

  @override
  Duration get transitionDuration => const Duration(milliseconds: 200);

  @override
  bool get opaque => false;

  @override
  bool get barrierDismissible => true;

  @override
  Color get barrierColor => PinnedColors.surface.withValues(alpha: 0.4);

  @override
  String? get barrierLabel => null;

  @override
  bool get maintainState => true;

  @override
  Widget buildPage(
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
  ) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.transparent,
      body: Column(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          Expanded(
            child: GestureDetector(
              onTap: () => Navigator.of(
                context,
                rootNavigator: rootNavigator,
              ).pop(),
              child: Container(color: ColorManager.transparent),
            ),
          ),
          InRoomMessageInput(
            mention: mention,
            roomIdResolver: roomIdResolver,
            messageSender: messageSender,
            chatBanned: chatBannedResolver(),
            participantIds: participantIds,
            backgroundColor: ColorManager.white,
            inputBackgroundColor: ColorManager.white,
            textColor: ColorManager.black,
            textHintColor: ColorManager.black.withValues(alpha: 0.5),
            buttonColor: PinnedColors.gold,
            onSubmit: () {
              Navigator.of(
                context,
                rootNavigator: rootNavigator,
              ).pop();
            },
          ),
        ],
      ),
    );
  }

  @override
  Widget buildTransitions(BuildContext context, Animation<double> animation,
      Animation<double> secondaryAnimation, Widget child) {
    return FadeTransition(
      opacity: CurvedAnimation(
        parent: animation,
        curve: Curves.easeOut,
      ),
      child: child,
    );
  }
}
