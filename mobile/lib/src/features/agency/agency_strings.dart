
/// Strings owned by the agency feature (moved out of the base constants).
abstract final class AgencyStrings {
  static const String record = "Record";
  static const String shippingAgents = "Shipping Agents";
  static const String reels = "Reels";
  static const String diamond = "Diamond";
  static const String agencyHasNoOwner = "No owner has been appointed yet";
  static const String momentTarget = "Moment";
  static const String noAdminsAgency = "No admins";
  static const String agencySetting = "Agency Setting";
  static const String agencyID = "Agency ID";
  static const String hostCenter = "host center";
  static const String operator = "operator";
  static const String profits = "Profits";
  static const String profitsDescription =
      "Profits are transferred to your wallet immediately and automatically, and remain stored without any deductions or deductions, regardless of the method of exiting the agency. You can also withdraw them at any time directly from your wallet, without any restrictions or exceptions.";
  static const String pleaseEnterID = "Enter the user ID here";
  static const String public = "public";
  static const String target = "target";
  static const String record2 = "RECORD";
  static const String updateAgency = "Update Agency";
  static const String updateTimeEvery = "Update time every 10 minutes";
  static const String anchorSalary = "Agent Salary";
  static const String guildSalary = "Agency Salary";
  static const String mounthlyData = "Monthly Data";
  static const String agencyMounthlyData = "Agency Monthly Data";
  static const String onMicTime = "Mic Time";
  static const String effectDays = "Effect Days";
  static const String receivedGifts = "Received Gifts";
  static const String dailyData = "Daily Data";
  /// Host-center: the per-day table under the window figures. It is ALWAYS a
  /// day-by-day breakdown whatever the target period is, so it keeps a fixed
  /// name — reusing "Daily Data" printed the same heading twice on the screen
  /// once the block above started following a daily period.
  static const String dailyBreakdown = "Daily Breakdown";
  /// Host-center: what the host earned INSIDE the current target window — not
  /// a wallet balance, which is what the bare "Profits" wording suggested.
  static const String targetEarnings = "Target Earnings";
  /// Host-center: the figures block above the target card is scored over the
  /// CURRENT target window, so its heading follows the period. "Daily Data"
  /// and "Monthly Data" already exist and are reused for the other two.
  static const String weeklyData = "Weekly Data";
  static const String fifteenDaysData = "15 Days Data";
  /// Host-center countdown to the end of the current target window.
  /// [remainingDaysAndTime] is the value shown once more than a day is left
  /// ({days} = whole days, {time} = HH:MM:SS); under a day only HH:MM:SS is
  /// shown. Keep {days}/{time} adjacent and unchanged when translating.
  static const String targetTimeRemaining = "Time Remaining";
  static const String remainingDaysAndTime = "{days}d {time}";
  /// Host-center: leave-agency flow. The value in [leaveWindowClosed] /
  /// [withdrawWindowClosed] / [minWithdrawNote] / [amountBelowMinWithdraw] is
  /// injected with `tr(namedArgs: {...})`, so the KEY never varies.
  static const String leaveAgency = "Leave Agency";
  static const String leaveAgencyConfirm =
      "Do you want to submit a request to leave the agency?";
  static const String leaveWindowClosed =
      "Leaving is available from day {from} to day {to}";
  static const String leaveRequestPending = "Your leave request is under review";
  /// Host-center: "Achieved Target" card + the "Targets" roster screen. These
  /// show only the public target requirements (diamonds / dollars / hours /
  /// days / moments / reels) — never the admin-only conversion rate or share.
  static const String achievedTarget = "Achieved Target";
  static const String targets = "Targets";
  static const String nextTargetEncourage = "Keep going to lock your next target";
  static const String remainingToNextTarget = "Remaining to next target";
  /// Host-center "Achieved Target" card: shown instead of the stats grid when
  /// the host hasn't reached the first target tier this month yet (no point
  /// showing every figure as a literal 0).
  static const String noTargetAchievedYet = "You haven't achieved a target yet";
  static const String noTargetAchievedYetGuidance =
      "Keep opening your own room, joining rooms, or going live to collect gifts";
  /// Withdraw screen: window + minimum guards.
  static const String withdrawWindowClosed =
      "Withdrawal is available from day {from} to day {to}";
  static const String amountBelowMinWithdraw =
      "The amount is below the minimum withdrawal ({min}\$)";
  static const String removeAnchor =
      "Are you sure you want to remove this host from your agency?";
  static const String withdrawMySalary = "Host Salary";
  static const String salaryNote = "in the wallet";
  // Deliberately reuses the "Agency Wallet" text/translations (below), not
  // "Agency Salary" — that text is shared with [guildSalary]'s stats-grid
  // column header, a different, unrelated meaning.
  static const String withdrawingTheAgencySalary = "Agency Wallet";
  /// Withdraw screen, agency context: shown as a non-dismissible top banner so
  /// the host never mistakes the agency wallet for their personal one.
  static const String agencyWalletWarning =
      "You are withdrawing from the agency wallet, not your personal wallet.";
  /// Agency wallet log (`agencies/agency-wallet-log`) — the agency's own
  /// ledger, entirely separate from [walletRecord]'s personal wallet-log.
  /// [agencyWalletLogHost] is only rendered when a row carries a `host`
  /// (e.g. target-achievement commissions); rows without one show just the
  /// title and amount.
  static const String agencyWalletRecord = "Agency Wallet Record";
  static const String agencyWalletLogHost = "Host: {host}";
  static const String addUserAgent =
      "Confirm to set this user as the Vice-Agent Master?";
  static const String removeUserAgent =
      "Confirm to remove this user as the Vice-Agent Master?";
  static const String userInfo = "User Info";
  static const String agreed = "Agreed";
  static const String rejected = "Rejected";
  static const String data = 'Data';
  static const String transferSuccess = "Transfer Successful!";
  static const String transferSuccessHint =
      "Your money has been transfered \n successfuly!";
  static const String transferAmount = "Transfer Amount";
  static const String officeAdmin = "Office Admin";
  static const String createAgency = "Create Agency";
  static const String theAmountOfDollars = 'Amount in dollars';
  static const String usd = "USD";
  static const String noRequestsNowTitle = "No Requests Now";
  static const String noRequestsNowSubTitle =
      "No Requests Now. Try again later";
  static const String noAgencyWithId = "No agency with this ID";
  static const String checkIdAndRetry = "Check the ID and try again.";
  static const String noAgencyDataNowTitle = "No Agency Data Now.";
  static const String noAgencyDataNowSubTitle =
      "No Agency Data Now. Try again later";
  static const String noAgencyHostsNowTitle = "No Agency Hosts Data Now.";
  static const String noAgencyHostsNowSubTitle =
      "No Agency Hosts Data Now. Try again later";
  static const String noAgencyAdminsNowTitle = "No Agency Admins Data Now.";
  static const String noAgencyAdminsNowSubTitle =
      "No Agency Admins Data Now. Try again later";
  static const String noHostsDataNowTitle = "No Hosts Data Now.";
  static const String noHostsDataNowSubTitle =
      "No Hosts Data Now. Try again later";
  static const String sendToUser = "Send to User";
  static const String sendToShippingAgent = "Send to Shipping Agent";
  /// Unified send flow (self / user / agency): the "send to myself" option,
  /// the live USD -> coins preview under the amount field, and the shared
  /// confirmation messages. [coinsPreviewLabel] / [confirmSelfTransferMessage]
  /// / [confirmSendToUserMessage] / [confirmSendToAgencyMessage] are injected
  /// with `tr(namedArgs: {...})`, so the KEY never varies.
  static const String sendToMyself = "Send to Myself";
  static const String coinsPreviewLabel = "= {coins} Coins";
  static const String coinsPreviewUnavailable =
      "The value will be calculated at confirmation";
  static const String confirmSelfTransferMessage =
      "{amount} will be deducted from your balance and {coins} coins will be added to your wallet. Confirm?";
  static const String confirmSendToUserMessage =
      "{amount} will be deducted from your balance and {coins} coins will be sent to this user. Confirm?";
  static const String confirmSendToAgencyMessage =
      "{amount} will be deducted from your balance and {coins} coins will be sent to this shipping agency. Confirm?";
  static const String insufficientBalanceForTransfer =
      "Insufficient balance for this transfer";
  static const String agencyAddInfo = 'Add your agency information';
  static const String agencyInfoMissingTitle = 'Your agency information is missing';
  static const String agencyInfoMissingHint = "Add your agency's picture and bio to open the Agency Center";
  static const String agencyAddBio = 'Add your bio';
  static const String agencyAddImage = 'Add your image';
  static const String agencyAddPhone = 'Add your phone';
  static const String agencyAddName = 'Add your name';
  static const String userType_ = "User Type";
  static const String walletRecord = "Wallet record";
  static const String agencyHeros = "Agency Heros";
  static const String agencyAdmins = "Agency Admins";
  static const String agencyStars = "Agency Stars";
  static const String noStars = 'No Stars';
  static const String noHeros = 'No Heros';
  static const String transferNote =
      'Contact the agency first and agree on the payment and how the money is exchanged outside the app.';
  static const String top3Supporters = 'top Supporters';
  static const String chart = 'chart';
  static const String agencies = "Agencies";
  static const String searchAgencyID = "Search for agency ID";
  // the agency list with no agency in it (Create Agency stays the page's button)
  static const String noAgenciesYet = "No agencies yet";
  static const String noAgenciesYetHint = "Find an agency by its ID to join it, or create your own.";
  static const String findAgency = "Find an agency";
  static const String joinRequest = "Join request submitted";
  // Action Buttons
  static const withdraw = "Withdraw";
  static const String noDataAvailable = "No data available";
  static const String bioLabel = "Bio";
  static const String enterYourBio = "Enter your bio";
  static const String noDataLabel = "No data";
  static const String daily = "Daily";
  static const String weekly = "Weekly";
  static const String monthly = "Monthly";
  static const String diamonds = "Diamonds";
  static const String error = "Error";
  static const String addAdmin = "Add Admin";
  static const String removeAdmin = "Remove Admin";
  static const String join = "Join";
  static const String joinRequests = "Join Requests";
  static const String agencyCenter = "Agency Center";
  static const String agency1 = "Agency";
  // the visitor's agency page (owner 11-27 design): every text is a key the server's agencies language file translates
  static const String aboutAgency = "About this agency";
  static const String agencyManagement = "Agency management";
  static const String agencyMembersLabel = "Agency members";
  static const String agencyManagersLabel = "Agency managers";
  static const String agencyCountryLabel = "Agency country";
  static const String waitingForStar = "Waiting for a star";
  static const String viewAllStars = "View all stars";
  static const String hostsAgencyType = "Hosts agency";
  static const String shippingAgencyType = "Shipping agency";
  static const String agencyOwner = "Agency Owner";
  static const String userID = "User ID";
  static const String balanceTransfer = "Balance Transfer";
  static const String availableBalance = "Available Balance";
  static const String dollarsBalance = "Dollars balance";
  static const String amount = "Amount";
  static const String achieved = "Achieved";
  static const String refuse = "Reject";
  static const String amountYouWantToTransfer =
      "Enter amount you want to transfer";
  static const String pleaseEnterQuantity = "Please Enter Quantity";
  static const String transfer = "Transfer";
  static const String noRecordsNowTitle = "No Records Now";
  static const String noRecordsNowSubTitle = "No Records Now. Try again later";
  static const String done = "Done";
  static const String accept = 'Accept';
  static const String theLevel = "Level";
  static const String noUsersHour = "No leading users this hour so far!";
  static const String noUsersHourMsg =
      "The hourly leaderboard will update shortly!";
  static const String noUsersToday = "No leading users for today so far!";
  static const String noUsersWeekly = "No leading users this week so far!";
  static const String noUsersMonthly = "No leading users this month so far!";
  static const String noUsersTodayMsg =
      "The leaderboard will update as more users join!";
  static const String noUsersWeeklyMsg =
      "The weekly leaderboard will update shortly!";
  static const String noUsersMonthlyMsg =
      "The monthly leaderboard is updating—check back soon!";
  static const String hours = 'hours';
  static const String roomTargetFifteenDays = "15 Days";
}
