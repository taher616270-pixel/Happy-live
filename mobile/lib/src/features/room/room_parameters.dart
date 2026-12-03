import 'dart:io';
import 'package:general/src/core/index.dart';

class GetConfigKeyPram extends Equatable {
  final String? specialMessage;

  const GetConfigKeyPram({
    this.specialMessage,
  });

  @override
  List<Object?> get props => [specialMessage];
}

class GetAllUserPram {
  final String page;
  List<String>? usersId;
  final String ownerId;

  GetAllUserPram({required this.ownerId, required this.page, this.usersId});
}

class UploadSongParam extends Equatable {
  final File? song;
  final String? songImage;
  final String? preSignedUrl;
  final String? description;
  final String? backendName;

  /// Real display title of the song (track metadata or the picked file name).
  /// The storage object name is random, so without this the backend can only
  /// show the random filename.
  final String? songName;

  const UploadSongParam({
    this.song,
    this.description,
    this.preSignedUrl,
    this.backendName,
    this.songImage,
    this.songName,
  });

  // copyWith method
  UploadSongParam copyWith({
    File? song,
    String? songImage,
    String? preSignedUrl,
    String? description,
    String? backendName,
    String? songName,
  }) {
    return UploadSongParam(
      song: song ?? this.song,
      preSignedUrl: preSignedUrl ?? this.preSignedUrl,
      description: description ?? this.description,
      backendName: backendName ?? this.backendName,
      songImage: songImage ?? this.songImage,
      songName: songName ?? this.songName,
    );
  }

  @override
  List<Object?> get props =>
      [song, description, preSignedUrl, backendName, songImage, songName];
}

// --- YouTube server-proxy params ---
