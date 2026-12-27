import 'package:general/src/components/web_view/web_view_routes.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/bloc/agency_search/loading_dialog_widget.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/bloc/agency_search/web_view_preloader.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/domain/entity/form_entity.dart';
import 'package:general/src/features/agency/domain/use_case/fetch_form_uc.dart';

part 'agency_search_event.dart';

part 'agency_search_state.dart';

class AgencySearchBloc extends Bloc<BaseAgencySearchEvent, AgencySearchState> {
  final AgencySearchUC agencySearchUC;
  final FetchFormUc fetchFormUc;
  String _latestQuery = '';

  /// The longest the agency list shows its spinner.
  static const Duration loadTimeout = Duration(seconds: 20);

  AgencySearchBloc({
    required this.agencySearchUC,
    required this.fetchFormUc,
  }) : super(AgencySearchState()) {
    on<FetchFixedAgencyEvent>(
      (event, emit) async {
        emit(state.copyWith(state: RequestState.loading));

        final result = await agencySearchUC(AgencySearchParam(id: event.id));
        result.fold(
          (left) {
            emit(state.copyWith(
              state: RequestState.error,
              error: NetworkExceptions.getErrorMessage(left),
            ));
          },
          (right) {
            emit(
              state.copyWith(
                state: RequestState.loaded,
                agencySearchModel: right.data,
              ),
            );
          },
        );
      },
    );

    on<FetchFormListEvent>(
      (event, emit) async {
        showCustomLoadingDialog(event.context);
        emit(state.copyWith(formListState: RequestState.loading));

        // The dialog is not dismissible: whatever happens below, it comes
        // down. A form-list that never answers (or a preload that throws)
        // used to leave the loading dialog up for good.
        final result = await fetchFormUc(event.type).timeout(
          loadTimeout,
          onTimeout: () => const Left(RequestTimeout()),
        );

        if (result.isLeft()) {
          result.fold(
            (left) {
              if (event.context.mounted) Navigator.pop(event.context);
              emit(
                state.copyWith(
                  formListState: RequestState.error,
                  formListError: NetworkExceptions.getErrorMessage(left),
                ),
              );
            },
            (_) {},
          );
          return;
        }

        // Handle success case
        final right = result.getOrElse(() => throw Exception());

        if (right.data?.isNotEmpty == true) {
          final FormEntity? formEntity = right.data?.first;

          if (formEntity?.formType == "host_agency") {
            final token = Methods.getUserToken();
            final lang = Methods.getLang();

            final baseUrl = EndPoints.domainURL + (formEntity?.link ?? "");

            final uri = Uri.parse(baseUrl).replace(queryParameters: {
              ...Uri.parse(baseUrl).queryParameters,
              'token': token,
              'lang': lang,
            });

            Methods.printLog("final_uri ------> ${uri.toString()}");

            // Preload WebView before navigation. On web there is no
            // webview_flutter implementation: creating its controller
            // throws, the await never returned, and the loading dialog
            // stayed up although form-list had answered 200. The web
            // page itself is an iframe (WebViewEvents), so nothing to
            // preload there; a native preload failure just opens the
            // page unpreloaded instead of hanging the button.
            Object? preloadedController;
            if (!kIsWeb) {
              try {
                preloadedController =
                    await WebViewPreloader.preload(uri.toString());
              } catch (_) {
                preloadedController = null;
              }
            }

            // event.context may be stale after the preload await — guard it.
            if (event.context.mounted) {
              Navigator.pop(event.context);
              Navigator.pushNamed(
                event.context,
                WebViewRoutes.page,
                arguments: {
                  'url': uri.toString(),
                  'type': 'events',
                  'needLoading': kIsWeb,
                  'preloadedController': preloadedController,
                },
              );
            }
          } else {
            if (event.context.mounted) Navigator.pop(event.context);
          }
        } else {
          if (event.context.mounted) Navigator.pop(event.context);
        }

        emit(
          state.copyWith(
            formListState: RequestState.loaded,
            formListEntity: right.data,
          ),
        );
      },
    );

    on<FetchRegularAgencyEvent>((event, emit) async {
      final bool isFirstPage = !event.isLoadMore;
      final String currentSearchId = isFirstPage ? event.id : _latestQuery;

      if (isFirstPage) {
        _latestQuery = event.id;
        emit(state.copyWith(
          agencyState: RequestState.loading,
          agencyCurrentPage: 1,
          isPaginatingAgency: false,
          agencyMoreFailed: false,
        ));
      } else {
        if (state.isPaginatingAgency) return;
        emit(state.copyWith(
          isPaginatingAgency: true,
          agencyMoreFailed: false,
          agencyCurrentPage: state.agencyCurrentPage + 1,
        ));
      }

      final int currentPage = state.agencyCurrentPage;
      // The list is a POST (no retry, the client's 30 s per phase): the spinner stops at [loadTimeout] with the error panel.
      final result = await agencySearchUC(
        AgencySearchParam(id: currentSearchId, page: '$currentPage'),
      ).timeout(loadTimeout, onTimeout: () => const Left(RequestTimeout()));

      if (_latestQuery != currentSearchId) {
        return;
      }

      result.fold(
        (left) {
          if (!isFirstPage) {
            // a next page that failed keeps the list on the screen, with a retry under it; the retry asks the same page again
            emit(state.copyWith(
              isPaginatingAgency: false,
              agencyMoreFailed: true,
              agencyCurrentPage: currentPage - 1,
            ));
            return;
          }
          emit(state.copyWith(
            // a lost connection is the offline panel, any other failure the error panel
            agencyState: handleErrorResponse(left),
            isPaginatingAgency: false,
            error: NetworkExceptions.getErrorMessage(left),
          ));
        },
        (right) {
          final mergedAgencies = handlePaginationResponse<AgenciesEntity>(
            result: right.data?.agencies,
            currentList: state.agencyModel?.agencies ?? const [],
            currentPage: currentPage,
          );
          final mergedMasters = handlePaginationResponse<AgencyMastersEntity>(
            result: right.data?.agencyMasters,
            currentList: state.agencyModel?.agencyMasters ?? const [],
            currentPage: currentPage,
          );
          emit(state.copyWith(
            // no agency at all is its own state (the panel that says so, with the way to join or create), not an empty list
            agencyState: mergedAgencies.isEmpty ? RequestState.empty : RequestState.loaded,
            agencyModel: AgencySearchModel(
              agencies: mergedAgencies,
              agencyMasters: mergedMasters,
            ),
            agencyLastPage: right.paginates?.lastPage ?? state.agencyLastPage,
            isPaginatingAgency: false,
          ));
        },
      );
    });

    on<JoinAgencyLocalEvent>((event, emit) {

      final agencyModel = state.agencyModel;
      final searchModel = state.agencySearchModel;

      if (agencyModel == null && searchModel == null) {
        return;
      }

      /// helper to update agency list
      List<AgenciesEntity>? updateAgencies(List<AgenciesEntity>? agencies) {
        if (agencies == null || agencies.isEmpty) return agencies;

        final index = agencies.indexWhere(
              (a) => a.id.toString() == event.agencyId,
        );

        if (index == -1) return agencies;


        final updated = List<AgenciesEntity>.from(agencies);
        updated[index] = updated[index].copyWith(isJoinRequest: true);



        return updated;
      }

      final updatedAgencyModel = agencyModel?.copyWith(
        agencies: updateAgencies(agencyModel.agencies),
      );

      final updatedSearchModel = searchModel?.copyWith(
        agencies: updateAgencies(searchModel.agencies),
      );

      /// 🔥 build NEXT STATE
      final nextState = state.copyWith(
        agencyModel: updatedAgencyModel,
        agencySearchModel: updatedSearchModel,
      );

      /// 🚀 emit NEXT STATE
      emit(nextState);





    });


    on<ResetAgencyEvent>(
      (event, emit) async {
        _latestQuery = '';
        emit(
          state.copyWith(
            agencyModel: AgencySearchModel(),
            agencyState: RequestState.idle,
            agencyCurrentPage: 1,
            agencyLastPage: -1,
            isPaginatingAgency: false,
            agencyMoreFailed: false,
            error: null,
          ),
        );
      },
    );
  }

  /// The next page, once [controller] reaches its bottom. The list and the search by ID over it are open together: each passes its own controller
  /// (one shared controller had two positions, and the search never asked its next page).
  void loadMoreAt(ScrollController controller) {
    // after a failed next page only the retry under the list asks again (each scroll at the bottom would otherwise send it)
    if (state.agencyMoreFailed) return;
    handleScrollListener(
      controller: controller,
      currentPage: state.agencyCurrentPage,
      lastPage: state.agencyLastPage,
      fun: () {
        add(FetchRegularAgencyEvent(id: _latestQuery, isLoadMore: true));
      },
    );
  }

  /// The retry under the list after a next page failed: the same page, for the same query.
  void retryMore() => add(FetchRegularAgencyEvent(id: _latestQuery, isLoadMore: true));
}
