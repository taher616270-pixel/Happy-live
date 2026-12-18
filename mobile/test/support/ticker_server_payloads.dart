/// The banner messages exactly as the server sends them (backend int/final-srv 0db4415f3f), as the JSON text the
/// connection hands over. Change one only when the server's code changes.
abstract final class TickerServerPayloads {
  const TickerServerPayloads._();

  /// On the `ticker` channel, event `Ticker`: Modules/VoiceRooms/Gifts/Events/GiftBannerEvent::broadcastWith
  /// (`{event: 'gift_banner', gift: <KEYS>}`).
  static const String giftOutside =
      '{"event":"gift_banner","gift":{"num_gift":3,"s_image":"","r_image":"","gift_img":"","is_password":false,'
      '"place_id":12,"room_owner_id":30,"room_type":"audio","gift_price":5000,"room_name":"R","room_cover":"",'
      '"room_background":"","room_mode":0,"room_uid":300}}';

  /// On the `ticker` channel, event `Ticker`: Modules/VoiceRooms/Gifts/Lucky/RoomLuckyPlace (the `$banner`, line 228).
  static const String luckyOutside =
      '{"messageContent":{"msg":"SHBL","event":"win.lucky.gift.event","uid":7,"uImg":"","gImg":"","ownerId":30,'
      '"uName":"Sami","per":9000,"isPass":false,"gNum":90,"gift_price":100,"place_id":12,"room_name":"R",'
      '"room_cover":"","room_background":"","room_mode":0,"room_uid":300,"room_owner_id":30,"is_password":false,'
      '"room_type":"audio","win_id":"w-1"}}';

  /// On the `ticker` channel, event `Ticker`: Modules/GamesUtd/Jobs/BroadcastGameWin (the SHOWN keys of the
  /// controller's `messageContent`).
  static const String gameOutside =
      '{"messageContent":{"message":"SBG","event":"game.win.event","uName":"Sami","uImage":"","coins":"10K","gImage":""}}';

  /// On the `ticker` channel, event `Ticker`: Modules/SpecialMessage/Http/Services/SpecialMessageService::broadcast
  /// (`$ms`, through the opening-rooms request job).
  static const String specialOutside =
      '{"messageContent":{"msg":"specialMessage","event":"room.comment.event","uId":7,"umsg":"hello","oid":30,'
      '"ps":false,"room":{"id":12,"name":"R","cover":"","background":"","mode":0,"stream_type":false,'
      '"gift_price":0,"owner":{"id":30,"uid":300},"room_type":"audio"}}}';

  /// The room's own data channel: Modules/VoiceRooms/Gifts/Services/GiftLogService::buildStreamBannerJson.
  static const String giftInside =
      '{"messageContent":{"message":"showBanner","gift":{"num_gift":3,"s_image":"","r_image":"","gift_img":"",'
      '"is_password":false,"place_id":12,"room_owner_id":30,"room_type":"audio","gift_price":5000,"room_name":"R",'
      '"room_cover":"","room_background":"","room_mode":0,"room_uid":300}}}';

  /// The room's own data channel: RoomLuckyPlace (`$inRoom`, the banner plus `message`).
  static const String luckyInside =
      '{"messageContent":{"msg":"SHBL","event":"win.lucky.gift.event","uid":7,"uImg":"","gImg":"","ownerId":30,'
      '"uName":"Sami","per":9000,"isPass":false,"gNum":90,"gift_price":100,"place_id":12,"room_name":"R",'
      '"room_cover":"","room_background":"","room_mode":0,"room_uid":300,"room_owner_id":30,"is_password":false,'
      '"room_type":"audio","win_id":"w-2","message":"win.lucky.gift.event"}}';

  /// The room's own data channel: SpecialMessageService::broadcast (`$inRoom`).
  static const String specialInside =
      '{"messageContent":{"msg":"specialMessage","event":"room.comment.event","uId":7,"umsg":"hello","oid":30,'
      '"ps":false,"room":{"id":12,"name":"R","cover":"","background":"","mode":0,"stream_type":false,'
      '"gift_price":0,"owner":{"id":30,"uid":300},"room_type":"audio"},"message":"specialMessage"}}';
}
