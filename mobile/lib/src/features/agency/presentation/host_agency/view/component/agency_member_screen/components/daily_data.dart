import 'package:general/src/features/agency/agency_figure.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_host_report.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/agency_host_report/agency_host_report_bloc.dart';
import 'package:syncfusion_flutter_core/theme.dart';
import 'package:syncfusion_flutter_datagrid/datagrid.dart';

class DailyData extends StatefulWidget {
  final bool isAdmin;
  final AgencyHostReportState state;

  const DailyData({super.key, required this.isAdmin, required this.state});

  @override
  State<DailyData> createState() => _DailyDataState();
}

class _DailyDataState extends State<DailyData> {
  @override
  Widget build(BuildContext context) {
    return widget.isAdmin
        ? _AdminBody(state: widget.state)
        : _UserBody(state: widget.state);
    // return BlocBuilder<AgencyHostReportBloc, AgencyHostReportState>(
    //   bloc: di<AgencyHostReportBloc>(),
    //   builder: (context, state) {
    //     return AppAsyncView(
    //         reqState: state.requestState,
    //         title: AgencyStrings.noAgencyDataNowTitle.tr(),
    //         subTitle: AgencyStrings.noAgencyDataNowSubTitle.tr(),
    //         onTap: () {
    //           di<AgencyHostReportBloc>().add(
    //             AgencyHostReportEvent(
    //                 isFirsLoading: true,
    //                 mounth: '${DateTime.now().month}',
    //                 year: '${DateTime.now().year}'),
    //           );
    //         },
    //         child: widget.isAdmin
    //             ? _AdminBody(state: state)
    //             : _UserBody(state: state));
    //   },
    // );
  }
}

class _AdminBody extends StatelessWidget {
  final AgencyHostReportState state;

  const _AdminBody({required this.state});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(
        vertical: 10,
      ),
      child: _ReportDataTableBody(state: state),
    );
  }
}

class _UserBody extends StatelessWidget {
  final AgencyHostReportState state;

  const _UserBody({required this.state});

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: context.paddingSymmetric(
            horizontal: 15,
          ),
          child: TextWidget(
            AgencyStrings.dailyBreakdown.tr(),
            style:
                context.bodyMedium.size(15).colorExt(ColorManager.textPrimary),
          ),
        ),
        15.hBox,
        Padding(
          padding: context.paddingOnly(
            start: 15,
            end: 15,
            bottom: 0,
          ),
          child: _ReportDataTableBody(state: state),
        ),
      ],
    );
  }
}

class _ReportDataTableBody extends StatelessWidget {
  final AgencyHostReportState state;

  const _ReportDataTableBody({required this.state});

  @override
  Widget build(BuildContext context) {
    final dataSource = ReportDataSource(state.data?.dalyReports ?? []);

    return SizedBox(
      height: ScreenUtil().screenHeight * 0.42,
      child: SfDataGridTheme(
        data: SfDataGridThemeData(
          headerColor: ColorManager.primary.withValues(alpha: 100),
          gridLineColor: AppRole.border,
          frozenPaneLineColor: AppRole.border,
        ),
        child: Padding(
          padding: context.paddingOnly(bottom: 50),
          child: SfDataGrid(
            source: dataSource,
            frozenColumnsCount: 1,
            columnWidthMode: ColumnWidthMode.fill,
            showVerticalScrollbar: true,
            rowHeight: 60,
            headerRowHeight: 65,
            columns: [
              GridColumn(
                columnName: 'day',
                label: _HeaderLabel(AgencyStrings.data.tr()),
              ),
              GridColumn(
                columnName: 'minutes',
                label: _HeaderLabel(AgencyStrings.onMicTime.tr()),
              ),
              GridColumn(
                columnName: 'diamonds',
                label: _HeaderLabel(AgencyStrings.diamonds.tr()),
              ),
              GridColumn(
                columnName: 'active',
                label: _HeaderLabel(AgencyStrings.effectDays.tr()),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// A header of the daily table: centred, up to two lines, with a gap from the edges of its cell (a long one touched the edge).
class _HeaderLabel extends StatelessWidget {
  const _HeaderLabel(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
      child: Center(
        child: TextWidget(
          text,
          maxLines: 2,
          textAlign: TextAlign.center,
          style: context.bodyMedium.bold.colorExt(AppRole.onDark),
        ),
      ),
    );
  }
}

class ReportDataSource extends DataGridSource {
  List<DataGridRow> _rows = [];

  ReportDataSource(List<DalyReportsEntity> reports) {
    _rows = reports.map((report) {
      return DataGridRow(cells: [
        DataGridCell<String>(columnName: 'day', value: report.day.toString()),
        DataGridCell<String>(
            columnName: 'minutes',
            value: report.liveMinutesFormatted.toString()),
        DataGridCell<String>(
            columnName: 'diamonds', value: agencyFigure(report.diamonds)),
        DataGridCell<Widget>(
          columnName: 'active',
          value: report.isActiveDay!
              ? Container(
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: AppRole.success,
                  ),
                  child: Icon(Icons.check, color: AppRole.onDark, size: 16),
                )
              : const TextWidget("-"),
        ),
      ]);
    }).toList();
  }

  @override
  List<DataGridRow> get rows => _rows;

  @override
  DataGridRowAdapter buildRow(DataGridRow row) {
    return DataGridRowAdapter(
      cells: row.getCells().map<Widget>((cell) {
        if (cell.value is Widget) {
          return Center(child: cell.value);
        } else {
          return Center(
            child: TextWidget(
              cell.value.toString(),
              textAlign: TextAlign.center,
            ),
          );
        }
      }).toList(),
    );
  }
}
