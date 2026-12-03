/// How a follow or an unfollow ended. [ok] false with an [error] is a failed call.
class FollowOutcome {
  const FollowOutcome._(this.ok, this.error);

  const FollowOutcome.done() : this._(true, null);

  const FollowOutcome.failed(String error) : this._(false, error);

  final bool ok;
  final String? error;
}
