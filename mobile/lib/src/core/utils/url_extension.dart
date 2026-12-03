/// The lower-cased extension of the URL's PATH: a query string or fragment
/// (`.../w.webp?v=3`, signed links) never hides it.
String assetUrlExtension(String? url) {
  if (url == null || url.trim().isEmpty) return '';
  final raw = url.trim();
  final path = Uri.tryParse(raw)?.path ?? raw.split(RegExp(r'[?#]')).first;
  final dot = path.lastIndexOf('.');
  if (dot < 0 || dot < path.lastIndexOf('/')) return '';
  return path.substring(dot + 1).toLowerCase();
}
