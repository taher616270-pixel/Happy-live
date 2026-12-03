import 'package:general/src/core/index.dart';

abstract class BaseBuyCoinsEvent extends Equatable {
  const BaseBuyCoinsEvent();

  @override
  List<Object?> get props => [];
}

class BuyCoinsEvent extends BaseBuyCoinsEvent {
  final BuildContext context;
  final String method, productId;

  const BuyCoinsEvent({
    required this.method,
    required this.productId,
    required this.context,
  });
}

class RedirectLinkEvent extends BaseBuyCoinsEvent {
  final String? link;
  const RedirectLinkEvent({
    this.link,
  });

  @override
  List<Object?> get props => [link];
}
