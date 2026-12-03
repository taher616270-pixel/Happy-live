import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/core/index.dart';

class MomentEntity extends Equatable {
  final int momentId;
  final int userId;
  final String moment;
  final String momentImage;
  final int commentNum;
  final int likeNum;
  final int giftsCount;
  final int frameId;
  final String frame;
  final List<ImageModel> images;
  final String creeatedTime;
  final String userName;
  final String colorName;
  final String userImage;
  final String uid;
  final String receiverImage;
  final String senderImage;
  final int vip;
  final int gender;
  final int age;
  final bool hasColorName;
  final bool isLike;
  final bool isFriend;
  final bool isFollow;
  final List<int> typeUser;
  final UserLook? vipNew;
  final int viewsCount;
  final bool isFollowingAuthor;
  final String firstCommentName;
  final String firstCommentText;
  final int imageWidth;
  final int imageHeight;

  const MomentEntity({
    required this.momentId,
    required this.isLike,
    required this.uid,
    required this.hasColorName,
    required this.receiverImage,
    required this.senderImage,
    required this.vip,
    required this.isFollow,
    required this.gender,
    required this.age,
    required this.userId,
    required this.moment,
    required this.momentImage,
    required this.commentNum,
    required this.likeNum,
    required this.colorName,
    required this.images,
    required this.giftsCount,
    required this.creeatedTime,
    required this.userImage,
    required this.frameId,
    required this.frame,
    required this.userName,
    required this.isFriend,
    required this.typeUser,
    required this.vipNew,
    this.viewsCount = 0,
    this.isFollowingAuthor = false,
    this.firstCommentName = '',
    this.firstCommentText = '',
    this.imageWidth = 0,
    this.imageHeight = 0,
  });

  MomentEntity copyWith({
    int? momentId,
    int? userId,
    String? moment,
    String? colorName,
    String? momentImage,
    List<ImageModel>? images,
    int? commentNum,
    int? likeNum,
    int? giftsCount,
    int? frameId,
    int? gender,
    int? age,
    String? frame,
    String? creeatedTime,
    String? userName,
    String? userImage,
    String? uid,
    String? receiverImage,
    String? senderImage,
    int? vip,
    bool? hasColorName,
    bool? isLike,
    bool? isFriend,
    bool? isFollow,
    List<int>? typeUser,
    UserLook? vipNew,
    int? viewsCount,
    bool? isFollowingAuthor,
    String? firstCommentName,
    String? firstCommentText,
    int? imageWidth,
    int? imageHeight,
  }) {
    return MomentEntity(
      momentId: momentId ?? this.momentId,
      userId: userId ?? this.userId,
      moment: moment ?? this.moment,
      momentImage: momentImage ?? this.momentImage,
      commentNum: commentNum ?? this.commentNum,
      likeNum: likeNum ?? this.likeNum,
      giftsCount: giftsCount ?? this.giftsCount,
      frameId: frameId ?? this.frameId,
      frame: frame ?? this.frame,
      creeatedTime: creeatedTime ?? this.creeatedTime,
      userName: userName ?? this.userName,
      userImage: userImage ?? this.userImage,
      uid: uid ?? this.uid,
      colorName: colorName ?? this.colorName,
      isFollow: isFollow ?? this.isFollow,
      receiverImage: receiverImage ?? this.receiverImage,
      senderImage: senderImage ?? this.senderImage,
      vip: vip ?? this.vip,
      age: age ?? this.age,
      gender: gender ?? this.gender,
      images: images ?? this.images,
      hasColorName: hasColorName ?? this.hasColorName,
      isLike: isLike ?? this.isLike,
      isFriend: isFriend ?? this.isFriend,
      typeUser: typeUser ?? this.typeUser,
      vipNew: vipNew ?? this.vipNew,
      viewsCount: viewsCount ?? this.viewsCount,
      isFollowingAuthor: isFollowingAuthor ?? this.isFollowingAuthor,
      firstCommentName: firstCommentName ?? this.firstCommentName,
      firstCommentText: firstCommentText ?? this.firstCommentText,
      imageWidth: imageWidth ?? this.imageWidth,
      imageHeight: imageHeight ?? this.imageHeight,
    );
  }

  @override
  List<Object?> get props => [
        momentId,
        isLike,
        uid,
        isFollow,
        hasColorName,
        receiverImage,
        senderImage,
        vip,
        userId,
        moment,
        momentImage,
        colorName,
        commentNum,
        likeNum,
        giftsCount,
        creeatedTime,
        userImage,
        frameId,
        frame,
        gender,
        age,
        images,
        userName,
        isFriend,
        typeUser,
        vipNew,
        viewsCount,
        isFollowingAuthor,
        firstCommentName,
        firstCommentText,
        imageWidth,
        imageHeight,
      ];
}

class ImageModel {
  final String image;
  final bool isLocal;

  ImageModel({required this.image, this.isLocal = false});

  factory ImageModel.fromJson(Map<String, dynamic> json) {
    return ImageModel(image: parseValue(json['image'], ''));
  }

  Map<String, dynamic> toJson() {
    return {
      'image': image,
    };
  }
}
