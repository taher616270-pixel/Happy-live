import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment.dart';

class MomentStates extends Equatable {
  final List<MomentEntity> moments;
  final List<MomentEntity> searchMoments;
  final RequestState reqState;
  final RequestState reqSearchState;
  //final TextEditingController createMomentController;

  final List<MomentEntity> myMoments;
  final RequestState myReqState;
  final String myMessage;

  final String message;
  final String searchMessage;

  final bool isAddMoment;

  final RequestState reportMomentReqState;
  final String reportMomentMessage;

  final RequestState addMomentReqState;
  final String addMomentMessage;

  final File? image;

  final RequestState deleteMomentReqState;
  final String deleteMomentMessage;

  final RequestState likeMomentReqState;
  final String likeMomentMessage;
  final int currentPageMoment,
      lastPageMoment,
      lastPageMyMoment,
      currentPageMyMoment,
      currentPageSearchMoment,
      lastPageSearchMoment;
  final ScrollController scrollControllerMyMoment;
  final ScrollController scrollControllerMoment;
  final ScrollController scrollControllerSearchMoment;
  final List<File> multiImages;
  final bool isFormValid;
  final bool showEmoji;
  final bool isPaginatingMoment;
  final bool isPaginatingSearchMoment;

  /// The cursor of the next page of the feed ('' before the first page); the feed has more pages while [lastPageMoment] is ahead of [currentPageMoment].
  final String feedCursor;
  final String searchQuery;
  final int searchTotal;

  const MomentStates({
    this.moments = const [],
    this.myMoments = const [],
    this.myReqState = RequestState.loading,
    this.myMessage = '',
    this.searchMoments = const [],
    this.searchMessage = '',
        this.isFormValid =false ,
        this.showEmoji =false ,
        this.isPaginatingMoment = false,
        this.isPaginatingSearchMoment = false,
    this.feedCursor = '',
    this.searchQuery = '',
    this.searchTotal = 0,

    this.reqSearchState = RequestState.loading,
    this.reqState = RequestState.loading,
    this.message = '',
    this.addMomentReqState = RequestState.idle,
    this.reportMomentReqState = RequestState.idle,
    this.addMomentMessage = '',
    this.reportMomentMessage = '',
    this.image,
    this.deleteMomentReqState = RequestState.loading,
    this.deleteMomentMessage = '',
    this.likeMomentReqState = RequestState.loading,
    this.likeMomentMessage = '',
    this.lastPageMoment = -1,
    this.lastPageMyMoment = -1,
    this.currentPageMoment = 1,
    this.currentPageMyMoment = 1,
    this.multiImages = const [],
    this.lastPageSearchMoment = -1,
    this.currentPageSearchMoment = 1,
    required this.scrollControllerMyMoment,
    required this.scrollControllerMoment,
    required this.scrollControllerSearchMoment,
    //required this.createMomentController,
    this.isAddMoment = true,
  });

  MomentStates copyWith(
      {
        List<MomentEntity>? moments,
      RequestState? reqState,
      String? message,
      List<MomentEntity>? myMoments,
      RequestState? myReqState,
      String? myMessage,
      List<MomentEntity>? searchMoments,
      String? searchMessage,
      RequestState? reqSearchState,
      RequestState? addMomentReqState,
      RequestState? reportMomentReqState,
      String? addMomentMessage,
      String? reportMomentMessage,
      File? image,
      bool isImageNull = false,
      RequestState? deleteMomentReqState,
      String? deleteMomentMessage,
      RequestState? likeMomentReqState,
      String? likeMomentMessage,
      int? currentPageMyMoment,
      int? lastPageMyMoment,
      int? currentPageMoment,
      int? lastPageMoment,
      int? currentPageSearchMoment,
      int? lastPageSearchMoment,
      List<File>? multiImages,
      bool? isAddMoment,
      ScrollController? scrollControllerMyMoment,
      ScrollController? scrollControllerMoment,
      ScrollController? scrollControllerSearchMoment,
      String? createMomentController,
     bool? isFormValid,
     bool? showEmoji,
     bool? isPaginatingMoment,
     bool? isPaginatingSearchMoment,
      String? feedCursor,
      String? searchQuery,
      int? searchTotal,
      }) {
    return MomentStates(
      moments: moments ?? this.moments,
      myMoments: myMoments ?? this.myMoments,
      myReqState: myReqState ?? this.myReqState,
      myMessage: myMessage ?? this.myMessage,
      searchMessage: searchMessage ?? this.searchMessage,
      searchMoments: searchMoments ?? this.searchMoments,
      reqSearchState: reqSearchState ?? this.reqSearchState,
      isAddMoment: isAddMoment ?? this.isAddMoment,
      reqState: reqState ?? this.reqState,
      message: message ?? this.message,
      addMomentReqState: addMomentReqState ?? this.addMomentReqState,
      reportMomentReqState: reportMomentReqState ?? this.reportMomentReqState,
      addMomentMessage: addMomentMessage ?? this.addMomentMessage,
      reportMomentMessage: reportMomentMessage ?? this.reportMomentMessage,
      image: isImageNull ? null : image ?? this.image,
      deleteMomentReqState: deleteMomentReqState ?? this.deleteMomentReqState,
      deleteMomentMessage: deleteMomentMessage ?? this.deleteMomentMessage,
      likeMomentReqState: likeMomentReqState ?? this.likeMomentReqState,
      likeMomentMessage: likeMomentMessage ?? this.likeMomentMessage,
      lastPageMoment: lastPageMoment ?? this.lastPageMoment,
      currentPageMoment: currentPageMoment ?? this.currentPageMoment,
      lastPageMyMoment: lastPageMyMoment ?? this.lastPageMyMoment,
      currentPageMyMoment: currentPageMyMoment ?? this.currentPageMyMoment,
      lastPageSearchMoment: lastPageSearchMoment ?? this.lastPageSearchMoment,
      currentPageSearchMoment:
          currentPageSearchMoment ?? this.currentPageSearchMoment,
      scrollControllerMyMoment:
          scrollControllerMyMoment ?? this.scrollControllerMyMoment,
      scrollControllerMoment:
          scrollControllerMoment ?? this.scrollControllerMoment,
      scrollControllerSearchMoment:
          scrollControllerSearchMoment ?? this.scrollControllerSearchMoment,
      multiImages: multiImages ?? this.multiImages,
      // createMomentController:
      //     this.createMomentController.copyWith(text: createMomentController),

      isFormValid: isFormValid??this.isFormValid,
      showEmoji: showEmoji??this.showEmoji,
      isPaginatingMoment: isPaginatingMoment ?? this.isPaginatingMoment,
      isPaginatingSearchMoment: isPaginatingSearchMoment ?? this.isPaginatingSearchMoment,
      feedCursor: feedCursor ?? this.feedCursor,
      searchQuery: searchQuery ?? this.searchQuery,
      searchTotal: searchTotal ?? this.searchTotal,
    );
  }

  @override
  List<Object?> get props => [
        moments,
        reqState,
        myMoments,
        myReqState,
        myMessage,
        message,
        isAddMoment,
        reportMomentReqState,
        reportMomentMessage,
        addMomentReqState,
        addMomentMessage,
        image,
        deleteMomentReqState,
        deleteMomentMessage,
        likeMomentReqState,
        likeMomentMessage,
        currentPageMoment,
        currentPageMyMoment,
        lastPageMyMoment,
        scrollControllerMoment,
        lastPageMoment,
        currentPageSearchMoment,
        lastPageSearchMoment,
        scrollControllerMyMoment,
        scrollControllerSearchMoment,
        reqSearchState,
        searchMessage,
        searchMoments,
        multiImages,
        //createMomentController,
        isFormValid,
        showEmoji,
        isPaginatingMoment,
        isPaginatingSearchMoment,
        feedCursor,
        searchQuery,
        searchTotal,
      ];
}
