import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// What the server sends about the previous winner of an event, drawn on its home card / launch banner: the card image, the winner's
/// avatar (and the second member's for a couple) and the names.
class HomeEventCardData {
  const HomeEventCardData({this.image, this.avatar, this.secondAvatar, this.name, this.secondName});

  final String? image;
  final String? avatar;
  final String? secondAvatar;
  final String? name;
  final String? secondName;
}

/// The card of ONE kind of event on the home carousel and the launch banner. The id is the `event_type` the server sends
/// (a plain string); each event add-on registers its own card, and the carousel draws the plain card
/// image for a kind nobody registered (its add-on is not installed).
///
/// [artBottom] / [artImageSize] place the winner's avatar on the launch banner of that event (the default is used when null).
class HomeEventCard implements SlotEntry {
  const HomeEventCard({
    required this.id,
    required this.order,
    required this.feature,
    required this.builder,
    this.artBottom,
    this.artImageSize,
    this.artLayers,
    this.artEventType,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Widget Function(BuildContext context, HomeEventCardData data) builder;

  /// Distance of the winner's avatar from the banner's bottom edge.
  final double Function()? artBottom;

  /// Side of the winner's avatar on the banner.
  final double Function()? artImageSize;

  /// The launch banner of an event that is not "the banner image with one avatar on it" (a kind that draws two avatars and two names):
  /// what is stacked [beneath] the banner image and what is stacked [above] it. Null: the default draws the one-avatar banner.
  final ({List<Widget> beneath, List<Widget> above}) Function(BuildContext context, HomeEventCardData data)? artLayers;

  /// The name the server gives this kind of event on the OPENING banner when it is not [id] (some kinds have one name on the
  /// carousel and another on the opening banner).
  final String? artEventType;
}

final SlotRegistry<HomeEventCard> homeEventCards =
    SlotRegistry<HomeEventCard>('home.event_card');

/// The card registered for [eventType], or null (nobody registered it, or its feature is closed on the server).
HomeEventCard? homeEventCardFor(String? eventType) {
  if (eventType == null || eventType.isEmpty) return null;
  for (final card in homeEventCards.visible()) {
    if (card.id == eventType) return card;
  }
  return null;
}

/// The card of the event an OPENING banner announces: the one whose id or [HomeEventCard.artEventType] is [eventType].
HomeEventCard? homeEventCardForArt(String? eventType) {
  if (eventType == null || eventType.isEmpty) return null;
  for (final card in homeEventCards.visible()) {
    if (card.id == eventType || card.artEventType == eventType) return card;
  }
  return null;
}
