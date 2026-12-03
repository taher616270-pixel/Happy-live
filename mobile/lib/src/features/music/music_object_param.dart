import 'package:general/src/core/index.dart';

class MusicObjectParam extends Equatable {
  final String uri;

  final String name;
  final String artist;

  final int duration;
  final int id;

  const MusicObjectParam({
    required this.uri,
    required this.artist,
    required this.id,
    required this.name,
    required this.duration,
  });

  MusicObjectParam.fromJson(Map<String, dynamic> json)
      : name = json['name'],
        uri = json['uri'],
        artist = json['artist'],
        duration = json['duration'],
        id = json['id'];

  Map<String, dynamic> toJson() {
    return {
      'name': name,
      'artist': artist,
      'uri': uri,
      'id': id,
      'duration': duration
    };
  }

  @override
  List<Object?> get props => [uri, name, duration, id, artist];
}
