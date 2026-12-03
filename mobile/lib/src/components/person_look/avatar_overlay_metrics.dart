/// One ratio between an avatar's diameter and the box its overlay art is drawn
/// in, for every place a dressed avatar appears (profile page, room seat, ...).
/// Measured from the "me" page, where the frame sits right around the photo:
/// photo 75, frame box 130. A seat that draws the frame at another ratio shows
/// the ring smaller than the photo circle.
class AvatarOverlayMetrics {
  AvatarOverlayMetrics._();

  static const double ratio = 130 / 75;

  static double overlayFor(double avatarDiameter) => avatarDiameter * ratio;
}
