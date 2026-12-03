import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/moment/moment_user_fields.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/data/moment_feed_source.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'dart:async';
import 'dart:io';
import 'dart:developer';
import 'package:file_picker/file_picker.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/moment/domain/usecases/report_moment_uc.dart';
import 'package:general/src/features/moment/moment.dart';
import '../moment_likes_bloc/get_moment_likes_event.dart';
import '../moment_likes_bloc/moment_likes_bloc_bloc.dart';

class MomentBloc extends Bloc<MomentEvent, MomentStates> {
  final FetchMomentUseCase fetchMomentUseCase;
  final AddMomentUseCase addMomentUseCase;
  final DeleteMomentUseCase deleteMomentUseCase;
  final LikeMomentUseCase likeMomentUseCase;
  final ReportMomentUC reportMomentUC;
  final MomentFeedSource feedSource;

  MomentBloc({
    required this.feedSource,
    required this.fetchMomentUseCase,
    required this.addMomentUseCase,
    required this.deleteMomentUseCase,
    required this.likeMomentUseCase,
    required this.reportMomentUC,
  }) : super(MomentStates(
          scrollControllerMoment: ScrollController(),
          scrollControllerSearchMoment: ScrollController(),
          scrollControllerMyMoment: ScrollController(),
        )) {
    on<FetchMomentData>(fetchMoment);
    on<FetchSearchMomentData>(fetchSearchMoment);
    on<ClearSearchMomentsEvent>(_clearSearch);
    on<FetchMyMomentData>(fetchMyMoment);
    on<ReportMomentEvent>(_reportMoment);
    on<FetchMoreMoments>(fetchMoreMoment);
    on<InitializeFormEvent>(_initializeFormEvent);
    on<AddMomentData>(addMoment);
    on<DeleteMomentData>(deleteMoment);
    on<LikeMomentData>(likeMoment);
    on<PickImageMomentEvent>(_pickFileEvent);
    on<RemovePickedImageEvent>(_removePickFileEvent);
    on<RemoveMultiPickedImageEvent>(_removeMultiPickFileEvent);
    on<ChangeRankIconEvent>(_changeIcon);
    on<UpdateIsLikeEvent>(_updateIsLikeEvent);
    on<UpdateCommentEvent>(_updateCommentsEvent);
    on<UpdateGiftsCountEvent>(_updateGiftsCount);
    on<AddListenerMomentEvent>(_addEventListenerMoment);
    on<AddListenerMyMomentEvent>(_addEventListenerMyMoment);
    on<AddListenerSearchMomentEvent>(_addEventListenerSearchMoment);
    on<RemoveListenerMomentEvent>(_removeEventListenerMoment);
    on<RemoveListenerSearchMomentEvent>(_removeEventListenerSearchMoment);
    on<RemoveListenerMyMomentEvent>(_removeEventListenerMyMoment);
    on<AddListenerMyMomentWithoutControllerEvent>(
        _listenerMyMomentWithoutController);
    on<PickMultiPicEvent>(_pickMultiImages);
    on<UpdateValidationEvent>(_updateFormValidationEvent);
    on<MomentFollowEvent>(_momentFollowEvent);
    on<ShowEmojiPickerEvent>(_showEmojiPickerEvent);
    on<MomentShareEvent>(_momentShareEvent);
    on<RemoveMomentLocally>(_removeMomentLocallyEvent);
    on<ResetMyMomentsEvent>(_resetMyMoments);
  }

  Future<void> _momentShareEvent(
      MomentShareEvent event, Emitter<MomentStates> emit) async {
    List<MomentEntity> momentEntity = List.from(state.moments);
    momentEntity.removeWhere(
      (element) => element.momentId == event.currentMoment.momentId,
    );
    momentEntity.insert(0, event.currentMoment);
    emit(state.copyWith(moments: momentEntity));
  }

  Future<void> fetchSearchMoment(
      FetchSearchMomentData event, Emitter<MomentStates> emit) async {
    final query = event.query.trim();
    if (query.isEmpty) {
      emit(state.copyWith(searchMoments: const [], searchQuery: '', searchTotal: 0, reqSearchState: RequestState.empty, isPaginatingSearchMoment: false));
      return;
    }
    final bool first = event.isRefresh == true || query != state.searchQuery;
    final int page = first ? 1 : state.currentPageSearchMoment;
    if (first) {
      emit(state.copyWith(searchQuery: query, currentPageSearchMoment: 1, reqSearchState: RequestState.loading, searchMoments: const [], isPaginatingSearchMoment: false));
    } else {
      emit(state.copyWith(isPaginatingSearchMoment: true));
    }
    try {
      final result = await feedSource.search(query, page);
      // an answer for a query that is no longer the one on screen is dropped
      if (query != state.searchQuery) return;
      final list = first ? result.items : [...state.searchMoments, ...result.items.where((m) => !state.searchMoments.any((o) => o.momentId == m.momentId))];
      emit(state.copyWith(
        lastPageSearchMoment: result.lastPage,
        searchTotal: result.total,
        isPaginatingSearchMoment: false,
        searchMoments: list,
        reqSearchState: list.isEmpty ? RequestState.empty : RequestState.loaded,
      ));
    } catch (_) {
      emit(state.copyWith(reqSearchState: RequestState.error, isPaginatingSearchMoment: false, searchMessage: MomentStrings.loadFailed));
    }
  }

  void _clearSearch(ClearSearchMomentsEvent event, Emitter<MomentStates> emit) {
    emit(state.copyWith(searchMoments: const [], searchQuery: '', searchTotal: 0, currentPageSearchMoment: 1, reqSearchState: RequestState.loading, isPaginatingSearchMoment: false));
  }

  /// The one feed: the first page when [FetchMomentData.isRefresh] (or nothing is shown yet), else the page after the cursor.
  Future<void> fetchMoment(
      FetchMomentData event, Emitter<MomentStates> emit) async {
    final bool first = event.isRefresh == true || state.moments.isEmpty;
    if (first) {
      emit(state.copyWith(currentPageMoment: 1, feedCursor: '', isPaginatingMoment: false));
    } else {
      emit(state.copyWith(isPaginatingMoment: true));
    }
    try {
      final page = await feedSource.feed(first ? '' : state.feedCursor);
      final list = first ? page.items : [...state.moments, ...page.items.where((m) => !state.moments.any((o) => o.momentId == m.momentId))];
      emit(state.copyWith(
        feedCursor: page.nextCursor ?? '',
        // the scroll listener fetches while the current page is behind the last one
        lastPageMoment: page.hasMore ? state.currentPageMoment + 1 : state.currentPageMoment,
        isPaginatingMoment: false,
        moments: list,
        reqState: list.isEmpty ? RequestState.empty : RequestState.loaded,
      ));
    } catch (_) {
      emit(state.copyWith(reqState: RequestState.error, isPaginatingMoment: false, message: MomentStrings.loadFailed));
    }
  }

  Future<void> fetchMyMoment(
      FetchMyMomentData event, Emitter<MomentStates> emit) async {
    final result = await fetchMomentUseCase.call(MomentsParam(
        type: event.type,
        page: state.currentPageMyMoment.toString(),
        userId: event.userId));
    result.fold(
      (l) => emit(
        state.copyWith(
            myReqState: RequestState.error,
            myMessage: NetworkExceptions.getErrorMessage(l)),
      ),
      (r) {
        emit(state.copyWith(
          lastPageMyMoment: r.paginates?.lastPage,
          myReqState: handleLoadedResponse<List<MomentEntity>>(r.data),
          myMoments: handlePaginationResponse<MomentEntity>(
            result: r.data,
            currentList: state.myMoments,
            currentPage: state.currentPageMyMoment,
          ),
        ));
      },
    );
  }

  Future<void> _reportMoment(
      ReportMomentEvent event, Emitter<MomentStates> emit) async {
    emit(state.copyWith(
      reportMomentReqState: RequestState.loading,
    ));
    final result = await reportMomentUC.call(event.reportMomentParam);

    result.fold(
      (l) {
        emit(
          state.copyWith(
              reportMomentReqState: RequestState.error,
              reportMomentMessage: NetworkExceptions.getErrorMessage(l)),
        );

        Navigator.pop(event.context);
        AppToast.error(event.context, state.reportMomentMessage);
      },
      (r) {
        emit(state.copyWith(
            reportMomentMessage: r.message,
            reportMomentReqState: RequestState.loaded));
        Navigator.pop(event.context);
        AppToast.success(event.context, state.reportMomentMessage);
      },
    );
  }

  Future<void> fetchMoreMoment(
      FetchMoreMoments event, Emitter<MomentStates> emit) async {
    final result = await fetchMomentUseCase
        .call(MomentsParam(page: event.page, type: event.type));
    result.fold(
      (l) => emit(
        state.copyWith(
            reqState: RequestState.error,
            message: NetworkExceptions.getErrorMessage(l)),
      ),
      (r) {
        emit(state.copyWith(
          moments: [...state.moments, ...?r.data], // Append new data
          reqState: RequestState.loaded,
        ));
      },
    );
  }

  Future<void> _initializeFormEvent(
      InitializeFormEvent event, Emitter<MomentStates> emit) async {
    emit(state.copyWith(
      createMomentController: "",
      multiImages: [],
    ));
  }

  Future<void> addMoment(
      AddMomentData event, Emitter<MomentStates> emit) async {
    emit(state.copyWith(addMomentReqState: RequestState.loading));
    log(' Text Description: ${event.moment}');
    for (var i = 0; i < state.multiImages.length; i++) {
      log('MULTI image [$i]: ${state.multiImages[i].path}');
    }
    final result = await addMomentUseCase.call(AddMomentParametersUC(
      text: event.moment,
      multiImages: state.multiImages,
    ));
    result.fold(
      (l) {
        emit(
          state.copyWith(
              addMomentReqState: RequestState.error,
              addMomentMessage: NetworkExceptions.getErrorMessage(l)),
        );
        AppToast.error(event.context, state.addMomentMessage);
      },
      (r) {
        final myData = MyDataModel.getInstance();
        final optimisticMoment = MomentEntity(
          momentId: -DateTime.now().millisecondsSinceEpoch,
          userId: myData.id ?? 0,
          moment: event.moment,
          momentImage: '',
          commentNum: 0,
          likeNum: 0,
          giftsCount: 0,
          creeatedTime: DateTime.now().toIso8601String(),
          userImage: myData.profile?.image ?? '',
          userName: myData.name ?? '',
          uid: myData.uidText,
          colorName: UserLook.of(myData.extras).nameColor,
          hasColorName: UserLook.hasColoredName(myData.extras),
          isFollow: false,
          isLike: false,
          isFriend: false,
          receiverImage: '0',
          senderImage: '0',
          vip: 0,
          gender: myData.profile?.gender ?? 1,
          age: myData.profile?.age ?? 0,
          frameId: myData.frameId,
          frame: myData.extras.text('frame'),
          typeUser: const [],
          vipNew: UserLook.of(myData.extras),
          images: state.multiImages
              .map((file) => ImageModel(image: file.path, isLocal: true))
              .toList(),
        );
        emit(state.copyWith(
          addMomentMessage: r.message,
          addMomentReqState: RequestState.loaded,
          moments: [optimisticMoment, ...state.moments],
        ));
        emit(state.copyWith(addMomentReqState: RequestState.idle));
        add(const FetchMomentData());
      },
    );
  }

  Future<void> deleteMoment(
    DeleteMomentData event,
    Emitter<MomentStates> emit,
  ) async {
    emit(state.copyWith(deleteMomentReqState: RequestState.loading));
    AppToast.show(event.context, MomentStrings.deletingLabel.tr(), tone: AppToastTone.success, loading: true);

    final result = await deleteMomentUseCase.call(event.momentId);

    result.fold(
      (left) {
        final errorMsg = NetworkExceptions.getErrorMessage(left);
        emit(state.copyWith(
          deleteMomentReqState: RequestState.error,
          deleteMomentMessage: errorMsg,
        ));
        AppToast.error(event.context, errorMsg);
      },
      (right) {
        add(RemoveMomentLocally(
          momentId: int.parse(event.momentId),
          type: event.type,
        ));

        final momentIdStr = event.momentId;
        final updatedState = state.copyWith(
          deleteMomentReqState: RequestState.loaded,
          deleteMomentMessage: right.message,
          searchMoments: state.searchMoments
              .where((e) => e.momentId.toString() != momentIdStr)
              .toList(),
          myMoments: state.myMoments
              .where((e) => e.momentId.toString() != momentIdStr)
              .toList(),
          moments: state.moments
              .where((e) => e.momentId.toString() != momentIdStr)
              .toList(),
        );

        emit(updatedState);
        AppToast.success(event.context, right.message);
      },
    );
  }

  Future<void> likeMoment(
      LikeMomentData event, Emitter<MomentStates> emit) async {
    final result = await likeMomentUseCase.call(event.momentId);
    result.fold(
      (l) => emit(
        state.copyWith(
            likeMomentReqState: RequestState.error,
            likeMomentMessage: NetworkExceptions.getErrorMessage(l)),
      ),
      (r) {
        emit(state.copyWith(
          likeMomentMessage: r.data,
          likeMomentReqState: RequestState.loaded,
        ));
        di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
            momentId: event.momentId, page: "1", isLoading: false));
      },
    );
  }

  Future<void> _pickFileEvent(
    PickImageMomentEvent event,
    Emitter<MomentStates> emit,
  ) async {
    final ImagePicker picker = ImagePicker();
    try {
      final XFile? pickedFile =
          await Methods.pickImageSafely(picker, source: ImageSource.gallery);
      if (pickedFile != null) {
        File imageFile = File(pickedFile.path);
        emit(state.copyWith(image: imageFile));
      } else {
        emit(state.copyWith(isImageNull: true));
      }
    } catch (error) {
      emit(state.copyWith(isImageNull: true));
      throw '$error';
    }
  }

  Future<void> _pickMultiImages(
    PickMultiPicEvent event,
    Emitter<MomentStates> emit,
  ) async {
    List<File> files = [];
    FilePickerResult? result = await FilePicker.pickFiles(
      allowMultiple: true,
      type: FileType.custom,
      allowedExtensions: ['jpg', 'jpeg', 'png'],
    );

    if (result != null) {
      if (result.files.first.path!.toLowerCase().endsWith('.gif')) {
        Methods().showWarningGifDialog();
      }
      for (final file in result.files) {
        if (['jpg', 'jpeg', 'png'].contains(file.extension)) {
          final originalFile = File(file.path!);

          final xFile = XFile(originalFile.path);

          final compressedXFile = await Methods().compressFile(xFile: xFile);

          files.add(File(compressedXFile.path));
        }
      }

      final int remainingSlots = 9 - state.multiImages.length;

      if (files.length > remainingSlots) {
        files = files.sublist(0, remainingSlots);
      }

      emit(state.copyWith(
        multiImages: [...state.multiImages, ...files],
        isFormValid: true,
      ));
    }
  }

  Future<void> _removeMultiPickFileEvent(
    RemoveMultiPickedImageEvent event,
    Emitter<MomentStates> emit,
  ) async {
    final List<File> currentFiles = List.from(state.multiImages);
    currentFiles.removeAt(event.element);
    emit(state.copyWith(
        multiImages: currentFiles,
        isFormValid: currentFiles.isNotEmpty || event.moment.isNotEmpty));
  }

  Future<void> _removePickFileEvent(
    RemovePickedImageEvent event,
    Emitter<MomentStates> emit,
  ) async {
    emit(state.copyWith(image: null, isImageNull: true));
  }

  Future<void> _changeIcon(
    ChangeRankIconEvent event,
    Emitter<MomentStates> emit,
  ) async {
    emit(state.copyWith(isAddMoment: event.isAddMoment));
  }

  Future<void> _updateIsLikeEvent(
    UpdateIsLikeEvent event,
    Emitter<MomentStates> emit,
  ) async {
    try {
      // recommend moments
      if (event.type == MomentType.popular) {
        // Find the moment to update
        final List<MomentEntity> updatedMoments = state.moments.map((moment) {
          if (moment.momentId == event.momentId) {
            return moment.copyWith(
                isLike: event.isLike, likeNum: event.likeNum);
          }
          return moment;
        }).toList();

        emit(state.copyWith(
          moments: updatedMoments,
          reqState: RequestState.loaded,
        ));

        // di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
        //     momentId: event.momentId.toString(), page: "1", isLoading: false));
      }

      // follow moments
      if (event.type == MomentType.search) {
        final List<MomentEntity> updatedMoments =
            state.searchMoments.map((moment) {
          if (moment.momentId == event.momentId) {
            return moment.copyWith(
                isLike: event.isLike, likeNum: event.likeNum);
          }
          return moment;
        }).toList();

        emit(state.copyWith(
          searchMoments: updatedMoments,
          reqSearchState: RequestState.loaded,
        ));

        // di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
        //     momentId: event.momentId.toString(), page: "1" , isLoading: false));
      }
      if (event.type == MomentType.myMoment) {
        final List<MomentEntity> updatedMoments = state.myMoments.map((moment) {
          if (moment.momentId == event.momentId) {
            return moment.copyWith(
                isLike: event.isLike, likeNum: event.likeNum);
          }
          return moment;
        }).toList();

        emit(state.copyWith(
          myMoments: updatedMoments,
          // myReqState: RequestState.loaded,
        ));

        // di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
        //     momentId: event.momentId.toString(), page: "1", isLoading: false));
      }
    } catch (error) {
      throw 'Failed to update isLike: $error';
    }
  }

  void _updateGiftsCount(UpdateGiftsCountEvent event, Emitter<MomentStates> emit) {
    List<MomentEntity> withCount(List<MomentEntity> list) =>
        [for (final m in list) m.momentId == event.momentId ? m.copyWith(giftsCount: event.giftsCount) : m];
    emit(state.copyWith(moments: withCount(state.moments), searchMoments: withCount(state.searchMoments), myMoments: withCount(state.myMoments)));
  }

  Future<void> _momentFollowEvent(
    MomentFollowEvent event,
    Emitter<MomentStates> emit,
  ) async {
    PlaceActions.fire('social.follow', {'op': 'follow', 'userId': '${event.currentMoment.userId}', 'relationType': 'profile'});

    final List<MomentEntity> updatedMoments = state.moments.map((moment) {
      if (moment.userId == event.userID) {
        return moment.copyWith(
          isFollow: true,
        );
      }
      return moment;
    }).toList();

    final List<MomentEntity> updatedFollowMoments =
        state.searchMoments.map((moment) {
      if (moment.userId == event.userID) {
        return moment.copyWith(
          isFollow: true,
        );
      }
      return moment;
    }).toList();


    emit(state.copyWith(
      moments: updatedMoments,
      searchMoments: updatedFollowMoments,
      reqState: RequestState.loaded,
    ));
  }

  Future<void> _updateFormValidationEvent(
    UpdateValidationEvent event,
    Emitter<MomentStates> emit,
  ) async {
    bool isValid = event.moment.isNotEmpty || state.multiImages.isNotEmpty;
    if (state.isFormValid != isValid) {
      emit(state.copyWith(isFormValid: isValid));
    }
  }

  void _showEmojiPickerEvent(
    ShowEmojiPickerEvent event,
    Emitter<MomentStates> emit,
  ) {
    emit(state.copyWith(showEmoji: event.showEmoji));
  }

  Future<void> _updateCommentsEvent(
    UpdateCommentEvent event,
    Emitter<MomentStates> emit,
  ) async {
    try {
      // recommend moments
      if (event.type == MomentType.popular) {
        // Find the moment to update
        final List<MomentEntity> updatedMoments = state.moments.map((moment) {
          if (moment.momentId == event.momentId) {
            return moment.copyWith(commentNum: event.commentsNum);
          }
          return moment;
        }).toList();
        emit(state.copyWith(
          moments: updatedMoments,
          reqState: RequestState.loaded,
        ));
      }
      // follow moments
      if (event.type == MomentType.search) {
        final List<MomentEntity> updatedMoments =
            state.searchMoments.map((moment) {
          if (moment.momentId == event.momentId) {
            return moment.copyWith(commentNum: event.commentsNum);
          }
          return moment;
        }).toList();
        emit(state.copyWith(
          searchMoments: updatedMoments,
          reqSearchState: RequestState.loaded,
        ));
      }
      // user prfile moments
      if (event.type == MomentType.myMoment) {
        final List<MomentEntity> updatedMoments = state.myMoments.map((moment) {
          if (moment.momentId == event.momentId) {
            return moment.copyWith(commentNum: event.commentsNum);
          }
          return moment;
        }).toList();
        emit(state.copyWith(
          myMoments: updatedMoments,
        ));
      }
    } catch (error) {
      throw 'Failed to update isLike: $error';
    }
  }

  void _addEventListenerMoment(
    AddListenerMomentEvent event,
    Emitter<MomentStates> emit,
  ) {
    final visitScrollCtrl = state.scrollControllerMoment
      ..addListener(_listenerMoment);
    emit(state.copyWith(scrollControllerMoment: visitScrollCtrl));
  }

  void _addEventListenerSearchMoment(
    AddListenerSearchMomentEvent event,
    Emitter<MomentStates> emit,
  ) {
    final scrollCtrl = state.scrollControllerSearchMoment
      ..addListener(_listenerSearchMoment);
    emit(state.copyWith(scrollControllerSearchMoment: scrollCtrl));
  }

  void _addEventListenerMyMoment(
    AddListenerMyMomentEvent event,
    Emitter<MomentStates> emit,
  ) {
    final scrollCtrl = state.scrollControllerMyMoment
      ..addListener(() {
        _listenerMyMoment(event.userID);
      });
    emit(state.copyWith(scrollControllerMyMoment: scrollCtrl));
  }

  void _removeEventListenerMoment(
    RemoveListenerMomentEvent event,
    Emitter<MomentStates> emit,
  ) {
    final visitorsScroll = state.scrollControllerMoment
      ..removeListener(_listenerMoment);
    emit(state.copyWith(scrollControllerMoment: visitorsScroll));
  }

  void _removeEventListenerSearchMoment(
    RemoveListenerSearchMomentEvent event,
    Emitter<MomentStates> emit,
  ) {
    final scrollCtrl = state.scrollControllerSearchMoment
      ..removeListener(_listenerSearchMoment);
    emit(state.copyWith(scrollControllerSearchMoment: scrollCtrl));
  }

  void _listenerMyMomentWithoutController(
    AddListenerMyMomentWithoutControllerEvent event,
    Emitter<MomentStates> emit,
  ) {
    if (state.currentPageMyMoment < state.lastPageMyMoment) {
      final int currentPage = state.currentPageMyMoment + 1;
      emit(state.copyWith(currentPageMyMoment: currentPage));
      add(FetchMyMomentData(userId: event.userID, type: '1'));
    }
  }

  void _removeEventListenerMyMoment(
    RemoveListenerMyMomentEvent event,
    Emitter<MomentStates> emit,
  ) {
    final scrollCtrl = state.scrollControllerMyMoment
      ..removeListener(() {
        _listenerMyMoment(event.userID);
      });
    emit(state.copyWith(scrollControllerMyMoment: scrollCtrl));
  }

  void _listenerMoment() {
    handleScrollListener(
      controller: state.scrollControllerMoment,
      currentPage: state.currentPageMoment,
      lastPage: state.lastPageMoment,
      fun: () {
        final int currentPage = state.currentPageMoment + 1;
        emit(state.copyWith(currentPageMoment: currentPage));
        add(const FetchMomentData());
      },
    );
  }

  void _listenerSearchMoment() {
    handleScrollListener(
      controller: state.scrollControllerSearchMoment,
      currentPage: state.currentPageSearchMoment,
      lastPage: state.lastPageSearchMoment,
      fun: () {
        final int currentPage = state.currentPageSearchMoment + 1;
        emit(state.copyWith(currentPageSearchMoment: currentPage));
        add(FetchSearchMomentData(query: state.searchQuery));
      },
    );
  }

  void _listenerMyMoment(String userId) {
    handleScrollListener(
      controller: state.scrollControllerMyMoment,
      currentPage: state.currentPageMyMoment,
      lastPage: state.lastPageMyMoment,
      fun: () {
        final int currentPage = state.currentPageMyMoment + 1;
        emit(state.copyWith(currentPageMyMoment: currentPage));
        add(FetchMyMomentData(userId: userId, type: '1'));
      },
    );
  }

  void _resetMyMoments(
    ResetMyMomentsEvent event,
    Emitter<MomentStates> emit,
  ) {
    emit(state.copyWith(
      myMoments: [],
      myReqState: RequestState.loading,
      currentPageMyMoment: 1,
      lastPageMyMoment: -1,
    ));
  }

  Future<void> _removeMomentLocallyEvent(
    RemoveMomentLocally event,
    Emitter<MomentStates> emit,
  ) async {
    final momentIdStr = event.momentId.toString();

    switch (event.type) {
      case MomentType.search:
        emit(state.copyWith(
          searchMoments: state.searchMoments
              .where((e) => e.momentId.toString() != momentIdStr)
              .toList(),
        ));
        break;

      case MomentType.popular:
        emit(state.copyWith(
          moments: state.moments
              .where((e) => e.momentId.toString() != momentIdStr)
              .toList(),
        ));
        break;

      case MomentType.myMoment:
        emit(state.copyWith(
          myMoments: state.myMoments
              .where((e) => e.momentId.toString() != momentIdStr)
              .toList(),
        ));
        break;
    }
  }
}
