/// Where the conversation list moves next to reach a message far from the screen, and when to stop trying.
class JumpPlan {
  const JumpPlan._();

  /// How many times the list is moved toward a far message before the person is told it could not be reached.
  static int attemptsLimit = 40;

  static const double _guessPerMessage = 110;
  static const double _built = 600;

  /// What to do with the [attempt]th try (counting from 1) for the message at [index] of the loaded list.
  /// [builtLo]..[builtHi] are the indexes drawn on the last frame (null before any frame).
  static JumpStep next({
    required int index,
    required int attempt,
    required double pixels,
    required double viewport,
    required double min,
    required double max,
    int? builtLo,
    int? builtHi,
  }) {
    if (index < 0) return const JumpStep.stop();
    if (attempt > attemptsLimit) return const JumpStep.failed();
    var to = pixels;
    if (builtLo == null || builtHi == null) {
      to = index * _guessPerMessage;
    } else if (index > builtHi || index < builtLo) {
      final perMessage = (viewport + 2 * _built) / (builtHi - builtLo + 1);
      var move = (index - (builtLo + builtHi) / 2) * perMessage;
      final least = viewport * 0.5;
      if (move.abs() < least) move = move.isNegative ? -least : least;
      to = pixels + move;
    }
    return JumpStep.to(to.clamp(min, max).toDouble());
  }
}

class JumpStep {
  const JumpStep.to(double this.offset)
      : stopped = false,
        failed = false;
  const JumpStep.stop()
      : offset = null,
        stopped = true,
        failed = false;
  const JumpStep.failed()
      : offset = null,
        stopped = false,
        failed = true;

  final double? offset;
  final bool stopped;
  final bool failed;
}
