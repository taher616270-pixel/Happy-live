import 'package:reaction_askany/models/emotions.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/messages/messages.dart';

class ReactController {
  ReactController._privateConstructor();

  static final ReactController _instance =
  ReactController._privateConstructor();

  static ReactController get instance => _instance;

  /// The chips under a message: one per reaction, drawn with the same picture the picker shows, [mine] when I made it.
  static List<AppReaction> reactionsFor(MessagesEntity entity, {Object? myId}) {
    final counts = <Emotions, int>{};
    final mine = <Emotions>{};
    for (final r in entity.reacts ?? const <ReactEntity>[]) {
      final emotion = emotionFor(r.react);
      counts[emotion] = (counts[emotion] ?? 0) + 1;
      final by = r.userReact?.userId;
      if (myId != null && by != null && '$by' == '$myId') mine.add(emotion);
    }
    return [
      for (final c in counts.entries)
        AppReaction(
          emoji: c.key.name,
          count: c.value,
          mine: mine.contains(c.key),
          glyph: Image.asset(c.key.assetImage, width: 16, height: 16),
        ),
    ];
  }

  static Emotions emotionFor(String reactType) {
    switch (reactType) {
      case "like":
        return Emotions.like;
      case "wow":
        return Emotions.wow;
      case "love":
        return Emotions.love;
      case "care":
        return Emotions.care;
      case "angry":
        return Emotions.angry;
      case "haha":
        return Emotions.haha;
      default:
        return Emotions.like;
    }
  }

  static String keyOf(Emotions emotion) => instance._convertReactFromEnumToStringKey(emotion);

  String _convertReactFromEnumToStringKey(Emotions emotion) {
    switch (emotion) {
      case Emotions.like:
        return 'like';
      case Emotions.wow:
        return 'wow';
      case Emotions.haha:
        return 'haha';
      case Emotions.angry:
        return 'angry';
      case Emotions.care:
        return 'care';
      case Emotions.love:
        return 'love';
      }
  }

  Emotions? emotionPicked(MessagesEntity entity) {
    if (entity.reacts != null) {
      for (final element in entity.reacts!) {
        if (element.userReact?.userId == MyDataModel.getInstance().id) {
          return emotionFor(element.react);
        }
      }
    }
    return null;
  }

  void handlePressed(MessagesEntity entity, Emotions emotion) {
    final reactType = _convertReactFromEnumToStringKey(emotion);
    final messageId = int.tryParse('${entity.id}');

    di<FetchMessagesBloc>().add(
      LocalUpdateReactMessagesEvent(reactType: reactType, messageId: messageId),
    );
    di<ToggleAppBarBloc>().add(const InitAppBarEvent());
  }
}