/// The words of the wallet of the charging agency (keys are the English text; the translations are the feature's on the server). Nothing here is a price or a
/// coin figure: those come from the server as text.
abstract final class AgencyWalletStrings {
  static const String topupTitle = 'Top up balance';
  static const String chooseMethod = 'Choose the transfer method';
  static const String methodHint = 'Transfer the amount, then attach the receipt';
  static const String noMethods = 'No top-up methods are available';
  static const String chooseProduct = 'Choose the package';
  static const String noProducts = 'No packages in this method';
  static const String confirmTransfer = 'Confirm the transfer';
  static const String youWillGet = 'You will get';
  static const String amountToTransfer = 'Amount to transfer';
  static const String transferExactly = 'Transfer the exact amount, then attach the receipt';
  static const String transferDetails = 'Transfer details';
  static const String copy = 'Copy';
  static const String copied = 'Copied';
  static const String receiptTitle = 'Transfer receipt';
  static const String receiptHint = 'JPG, PNG or WebP, up to 5 MB';
  static const String receiptRequired = 'Attach the receipt of the transfer';
  static const String receiptTooLarge = 'The picture is larger than 5 MB';
  static const String receiptWrongType = 'Only JPG, PNG or WebP pictures are accepted';
  static const String receiptUploadFailed = 'The upload failed. Try again';
  static const String receiptUploaded = 'Uploaded';
  static const String receiptRemove = 'Remove';
  static const String receiptChange = 'Change';
  static const String transferDone = 'Transfer done';
  static const String sending = 'Sending…';
  static const String requestSent = 'Your request was sent';
  static const String requestSentHint = 'The coins are added when the request is approved';
  static const String myRequests = 'My requests';
  static const String noRequests = 'No requests yet';
  static const String requestStatusPending = 'Pending review';
  static const String requestStatusApproved = 'Approved';
  static const String requestStatusRejected = 'Rejected';
  static const String rejectReason = 'Reason';
  static const String retry = 'Try again';
  static const String loadFailed = 'Could not load. Try again';
  static const String sendFailed = 'Could not send the request';
  static const String requestSubmitted = 'Request sent';
  static const String requestApprovedStep = 'Approved by the admin';
  static const String requestRejectedStep = 'Rejected by the admin';
  static const String requestPendingStep = 'Waiting for the admin';
  static const String discountBadge = '-{percent}%';

  // withdraw
  static const String withdrawTitle = 'Withdraw';
  static const String availableToWithdraw = 'Available to withdraw';
  static const String heldForRequests = 'Held for open requests';
  static const String withdrawMethod = 'Withdrawal method';
  static const String noWithdrawMethods = 'No withdrawal methods are available';
  static const String coinsToWithdraw = 'Coins to withdraw';
  static const String minimumAmount = 'Minimum: {amount} USD';
  static const String maximumAmount = 'Maximum: {amount} USD';
  static const String commission = 'Commission {percent}%';
  static const String youReceive = 'You will receive';
  static const String quoteAmount = 'Amount';
  static const String quoteFee = 'Commission';
  static const String quoteNet = 'To receive';
  static const String requestWithdraw = 'Request withdrawal';
  static const String withdrawSent = 'Your withdrawal request was sent';
  static const String withdrawSentHint = 'The coins are held until the admin decides';
  static const String amountExceedsAvailable = 'The amount is more than what is available';
  static const String enterWholeCoins = 'Type the coins as a whole number';
  static const String fieldRequired = 'This field is required';
  static const String myWithdrawals = 'My withdrawals';
  static const String noWithdrawals = 'No withdrawal requests yet';
  static const String quoteFailed = 'Could not calculate the amount';

  // transfer
  static const String transferTitle = 'Transfer';
  static const String idLabel = 'User ID or agency number';
  static const String idHint = 'Type the ID';
  static const String nothingFound = 'Nothing was found for this ID';
  static const String chooseWho = 'This ID matches more than one. Choose';
  static const String kindUser = 'User';
  static const String kindAgency = 'Agency';
  static const String kindSelf = 'You';
  static const String coinsToSend = 'Number of coins';
  static const String yourBalance = 'Your balance now';
  static const String balanceAfter = 'After the transfer';
  static const String confirmTransferButton = 'Confirm transfer';
  static const String transferSent = 'The transfer was sent';
  static const String transferFailed = 'The transfer was not sent';
  static const String agencyFrozen = 'This agency is frozen';
  static const String zeroBalanceTitle = 'Your balance is zero';
  static const String zeroBalanceMessage = 'Top up your balance first';

  // history
  static const String historyTitle = 'History';
  static const String filterAll = 'All';
  static const String filterTopup = 'Top-up';
  static const String filterTransfer = 'Transfer';
  static const String filterWithdraw = 'Withdraw';
  static const String statusAll = 'All statuses';
  static const String noMovements = 'No movements yet';
  static const String noMatchingMovements = 'No movements with these filters';
  static const String movementTopup = 'Balance top-up';
  static const String movementTransferTo = 'Transfer to {name}';
  static const String movementWithdraw = 'Withdraw';
  static const String loadMore = 'Load more';

  // home
  static const String agencyTitle = 'Shipping agency wallet';
  static const String agencyBalance = 'Agency balance';
  static const String hideBalance = 'Hide the balance';
  static const String idLine = 'ID: {id}';
  static const String statusActive = 'Active';
  static const String statusFrozen = 'Frozen';
  static const String editAgencyData = 'Agency data';
  static const String zeroBalanceStrip = 'Your balance is zero. Top up to start transferring';
  static const String actionTransfer = 'Transfer';
  static const String actionWithdraw = 'Withdraw';
  static const String frozenBanner = 'The agency is frozen. Transfers, withdrawals and top-ups are stopped';
  static const String statsTitle = 'Statistics';
  static const String periodDay = 'Today';
  static const String periodWeek = 'Week';
  static const String periodMonth = 'Month';
  static const String statTransferred = 'Coins transferred';
  static const String statTopupsIn = 'Top-ups in';
  static const String statWithdrawn = 'Withdrawn';
  static const String statPending = 'Pending requests';
  static const String statPendingDetail = '{topups} top-up · {withdrawals} withdrawal';

  // the second round of the design review (khaled 11-18)
  static const String uploadReceipt = 'Upload the transfer picture';
  static const String attachToEnable = 'Attach the receipt to enable the button';
  static const String requestStatusTitle = 'Request status';
  static const String requestApprovedTitle = 'The request was approved';
  static const String requestRejectedTitle = 'The request was rejected';
  static const String requestPendingTitle = 'The request is under review';
  static const String requestNumber = 'Request number';
  static const String requestMethod = 'Method';
  static const String requestDate = 'Request date';
  static const String viewReceipt = 'View the receipt';
  static const String newRequest = 'New request';
  static const String rejectionReason = 'Reason for the rejection';
  static const String deductedFromAgency = 'The coins are deducted from the agency balance';
  static const String balanceBefore = 'Balance now';
  static const String balanceAfterLine = 'After the transfer';
  static const String uidLine = 'UID: {uid}';
  static const String agencyIdLine = 'ID: {id}';
  static const String quickAmounts = 'Quick amounts';
  static const String minimumCoins = 'Minimum: {amount}';
  static const String maximumCoins = 'Maximum: {amount}';
  static const String topupRequestsCount = '{count} top-up request under review|{count} top-up requests under review';
  static const String transfersCount = '{count} transfer|{count} transfers';
  static const String requestRowReason = 'Reason: {reason}';
}
