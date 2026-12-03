
#import "NativeVapView.h"
#import "UIView+VAP.h"
#import "QGVAPWrapView.h"


@interface NativeVapView : NSObject <FlutterPlatformView, VAPWrapViewDelegate>

- (instancetype)initWithFrame: (CGRect) frame
               viewIdentifier: (int64_t) viewId
                    arguments: (id _Nullable) args
                    mRegistrar: (NSObject<FlutterPluginRegistrar> *) registrar;

- (UIView*) view;

@end


@implementation NativeVapViewFactory {
    NSObject<FlutterPluginRegistrar> * _registrar;
}

- (instancetype)initWithRegistrar:(NSObject<FlutterPluginRegistrar> *)registrar {
    self = [super init];
    if (self) {
        _registrar = registrar;
    }
    return self;
}

- (NSObject<FlutterPlatformView> *)createWithFrame: (CGRect) frame
                                    viewIdentifier:(int64_t)viewId arguments:(id _Nullable)args {
    return [[NativeVapView alloc] initWithFrame:frame viewIdentifier:viewId arguments:args mRegistrar:_registrar];
}

- (NSObject<FlutterMessageCodec>*)createArgsCodec {
  return [FlutterStandardMessageCodec sharedInstance];
}

@end

@implementation NativeVapView {
    UIView *_view;
    NSObject<FlutterPluginRegistrar> * _registrar;
    QGVAPWrapView *_wrapView;
    // The reply a play call (playPath / playAsset) is still owed: answered when the clip ends or fails, once.
    FlutterResult _playResult;
    //播放中就是ture，其他状态false
    BOOL playStatus;
    NSNumber *_mode;
    BOOL _muted;
}

- (instancetype)initWithFrame:(CGRect)frame viewIdentifier:(int64_t)viewId arguments:(id)args mRegistrar:(NSObject<FlutterPluginRegistrar> *) registrar {
    if (self == [super init]) {
        playStatus = false;
        _view = [[UIView alloc] init];
        _registrar = registrar;
        FlutterMethodChannel* channel = [FlutterMethodChannel
            methodChannelWithName:[NSString stringWithFormat:@"flutter_vap_view_%lld",viewId]
                  binaryMessenger:registrar.messenger];
    
        
        [registrar addMethodCallDelegate: self channel:channel];
        
        _mode = args[@"contentMode"];
        _muted = [args[@"muted"] boolValue];
        [self configWrapView];
    }
    return self;
}

- (void)configWrapView {
    _wrapView = [[QGVAPWrapView alloc] initWithFrame:self.view.bounds];
    _wrapView.center = self.view.center;
//        _wrapView.autoDestoryAfterFinish = YES;
    _wrapView.contentMode = _mode.intValue;
    [self applyMute];
    [self.view addSubview:_wrapView];
}

#pragma mark --flutter调native回调
- (void)applyMute {
    SEL sel = NSSelectorFromString(@"setMute:");
    if (_wrapView && [_wrapView respondsToSelector:sel]) {
        void (*setMute)(id, SEL, BOOL) = (void (*)(id, SEL, BOOL))[_wrapView methodForSelector:sel];
        setMute(_wrapView, sel, _muted);
    } else if (_wrapView && _muted) {
        NSLog(@"flutter_vap2: the VAP view has no setMute: here, the clip keeps its sound");
    }
}

- (void)handleMethodCall:(FlutterMethodCall*)call result:(FlutterResult)result {
    // Answered on the spot: it must not replace the reply a playPath still owes.
    if ([@"setMute" isEqualToString:call.method]) {
        _muted = [call.arguments[@"muted"] boolValue];
        [self applyMute];
        result(@YES);
        return;
    }
    if ([@"setLoop" isEqualToString:call.method]) {
        result(@YES);
        return;
    }
    if ([@"stop" isEqualToString:call.method]) {
        // Answered on the spot: it must not take the place of the reply the playing clip still owes.
        if (_wrapView) {
//            [_wrapView removeFromSuperview];
            _wrapView.hidden = YES;
        }
        playStatus = false;
        [self stopWrapView];
        // The play still waiting is answered now, not when the clip would have ended.
        [self answerPlay:@{@"status":@"failure",@"errorMsg":@"stopped"}];
        result(@YES);
        return;
    }
    if (![@"playPath" isEqualToString:call.method] && ![@"playAsset" isEqualToString:call.method]) {
        result(FlutterMethodNotImplemented);
        return;
    }
    // A new play replaces the one waiting: that one is answered (superseded), never left hanging.
    [self answerPlay:@{@"status":@"failure",@"errorMsg":@"superseded"}];
    _playResult = result;

    if ([@"playPath" isEqualToString: call.method]) {
        [self playByPath:call.arguments[@"path"]];
    } else if ([@"playAsset" isEqualToString:call.method]) {
        //播放asset文件
        NSString* assetPath = [_registrar lookupKeyForAsset:call.arguments[@"asset"]];
        NSString* path = [[NSBundle mainBundle] pathForResource:assetPath ofType:nil];
        [self playByPath:path];
    }
}

/// Answers the waiting play call once (on the main queue); nothing waiting, nothing answered.
- (void)answerPlay:(NSDictionary *)payload {
    FlutterResult r = _playResult;
    _playResult = nil;
    if (!r) return;
    dispatch_async(dispatch_get_main_queue(), ^{
        r(payload);
    });
}

/// Stops the clip that is playing, where the VAP view can (stopHWDMP4); the view is only hidden otherwise.
- (void)stopWrapView {
    SEL sel = NSSelectorFromString(@"stopHWDMP4");
    if (_wrapView && [_wrapView respondsToSelector:sel]) {
        void (*stop)(id, SEL) = (void (*)(id, SEL))[_wrapView methodForSelector:sel];
        stop(_wrapView, sel);
    }
}

- (void)playByPath:(NSString *)path{
    //限制只能有一个视频在播放
    if (playStatus) {
        return;
    }
    
    if (_wrapView) {
        _wrapView.hidden = NO;
        _wrapView.frame = self.view.bounds;
    }
    else {
        [self configWrapView];
    }
    [self applyMute];
    [_wrapView vapWrapView_playHWDMP4:path repeatCount:0 delegate:self];
}


#pragma mark VAPWrapViewDelegate--播放回调
- (void) vapWrap_viewDidStartPlayMP4:(VAPView *)container{
    playStatus = true;
}

- (void) vapWrap_viewDidFailPlayMP4:(NSError *)error{
    NSDictionary *resultDic = @{@"status":@"failure",@"errorMsg":error.description};
    [self answerPlay:resultDic];
}

- (void) vapWrap_viewDidStopPlayMP4:(NSInteger)lastFrameIndex view:(VAPView *)container{
    playStatus = false;
}
    
-(void) vapWrap_viewDidFinishPlayMP4:(NSInteger)totalFrameCount view:(VAPView *)container {
    NSDictionary *resultDic = @{@"status":@"complete"};
    [self answerPlay:resultDic];
    playStatus = false;
}

- (UIView*)view {
    return _view;
}

@end
