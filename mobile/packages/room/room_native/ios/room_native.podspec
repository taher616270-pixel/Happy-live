Pod::Spec.new do |s|
  s.name             = 'room_native'
  s.version          = '1.0.0'
  s.summary          = 'Native side of the room feature: the app-kill quit_room call.'
  s.description      = 'Keeps the room credentials and posts quit_room when iOS terminates the app.'
  s.homepage         = 'https://example.com'
  s.license          = { :type => 'Proprietary' }
  s.author           = { 'UTD' => 'dev@example.com' }
  s.source           = { :path => '.' }
  s.source_files     = 'Classes/**/*'
  s.dependency 'Flutter'
  s.platform         = :ios, '12.0'
  s.swift_version    = '5.0'
end
