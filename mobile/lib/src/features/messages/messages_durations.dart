
String formatDuration(String? durationString) {
  if (durationString == null || durationString.isEmpty) {
    return '';
  }

  List<String> parts = durationString.split(':');

  int minutes, seconds;

  if (parts.length == 3) {
    minutes = int.tryParse(parts[1]) ?? 0;
    seconds = int.tryParse(parts[2].split('.')[0]) ?? 0;
  } else if (parts.length == 2) {
    minutes = int.tryParse(parts[0]) ?? 0;
    seconds = int.tryParse(parts[1].split('.')[0]) ?? 0;
  } else {
    return '00:00';
  }

  return '${minutes.toString().padLeft(2, '0')}:${seconds.toString().padLeft(2, '0')}';
}

String formatDurationFromDouble(double seconds) {
  Duration duration = Duration(seconds: seconds.toInt());
  String twoDigits(int n) => n.toString().padLeft(2, "0");
  String minutes = twoDigits(duration.inMinutes.remainder(60));
  String secs = twoDigits(duration.inSeconds.remainder(60));
  return "$minutes:$secs";
}
