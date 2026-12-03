{{-- The e-mail theme: the app palette (the six colours of Settings > App colors) through \App\Support\PanelTheme::mail(). An e-mail client cannot read a
     CSS variable, so the values are written into the rules here; no colour is typed in this file. --}}
@php $m = \App\Support\PanelTheme::mail(); @endphp
/* Base */

body,
body *:not(html):not(style):not(br):not(tr):not(code) {
    box-sizing: border-box;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif,
        'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol';
    position: relative;
}

body {
    -webkit-text-size-adjust: none;
    background-color: {{ $m["card"] }};
    color: {{ $m["muted"] }};
    height: 100%;
    line-height: 1.4;
    margin: 0;
    padding: 0;
    width: 100% !important;
}

p,
ul,
ol,
blockquote {
    line-height: 1.4;
    text-align: left;
}

a {
    color: {{ $m["link"] }};
}

a img {
    border: none;
}

/* Typography */

h1 {
    color: {{ $m["text"] }};
    font-size: 18px;
    font-weight: bold;
    margin-top: 0;
    text-align: left;
}

h2 {
    font-size: 16px;
    font-weight: bold;
    margin-top: 0;
    text-align: left;
}

h3 {
    font-size: 14px;
    font-weight: bold;
    margin-top: 0;
    text-align: left;
}

p {
    font-size: 16px;
    line-height: 1.5em;
    margin-top: 0;
    text-align: left;
}

p.sub {
    font-size: 12px;
}

img {
    max-width: 100%;
}

/* Layout */

.wrapper {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: {{ $m["body"] }};
    margin: 0;
    padding: 0;
    width: 100%;
}

.content {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    margin: 0;
    padding: 0;
    width: 100%;
}

/* Header */

.header {
    padding: 25px 0;
    text-align: center;
}

.header a {
    color: {{ $m["text"] }};
    font-size: 19px;
    font-weight: bold;
    text-decoration: none;
}

/* Logo */

.logo {
    height: 75px;
    max-height: 75px;
    width: 75px;
}

/* Body */

.body {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: {{ $m["body"] }};
    border-bottom: 1px solid {{ $m["border"] }};
    border-top: 1px solid {{ $m["border"] }};
    margin: 0;
    padding: 0;
    width: 100%;
}

.inner-body {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 570px;
    background-color: {{ $m["card"] }};
    border-color: {{ $m["border"] }};
    border-radius: 2px;
    border-width: 1px;
    margin: 0 auto;
    padding: 0;
    width: 570px;
}

/* Subcopy */

.subcopy {
    border-top: 1px solid {{ $m["border"] }};
    margin-top: 25px;
    padding-top: 25px;
}

.subcopy p {
    font-size: 14px;
}

/* Footer */

.footer {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 570px;
    margin: 0 auto;
    padding: 0;
    text-align: center;
    width: 570px;
}

.footer p {
    color: {{ $m["muted"] }};
    font-size: 12px;
    text-align: center;
}

.footer a {
    color: {{ $m["muted"] }};
    text-decoration: underline;
}

/* Tables */

.table table {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    margin: 30px auto;
    width: 100%;
}

.table th {
    border-bottom: 1px solid {{ $m["border"] }};
    margin: 0;
    padding-bottom: 8px;
}

.table td {
    color: {{ $m["muted"] }};
    font-size: 15px;
    line-height: 18px;
    margin: 0;
    padding: 10px 0;
}

.content-cell {
    max-width: 100vw;
    padding: 32px;
}

/* Buttons */

.action {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    margin: 30px auto;
    padding: 0;
    text-align: center;
    width: 100%;
}

.button {
    -webkit-text-size-adjust: none;
    border-radius: 4px;
    color: {{ $m["on_primary"] }};
    display: inline-block;
    overflow: hidden;
    text-decoration: none;
}

.button-blue,
.button-primary {
    background-color: {{ $m["primary"] }};
    border-bottom: 8px solid {{ $m["primary"] }};
    border-left: 18px solid {{ $m["primary"] }};
    border-right: 18px solid {{ $m["primary"] }};
    border-top: 8px solid {{ $m["primary"] }};
}

.button-green,
.button-success {
    color: {{ $m["on_success"] }};
    background-color: {{ $m["success"] }};
    border-bottom: 8px solid {{ $m["success"] }};
    border-left: 18px solid {{ $m["success"] }};
    border-right: 18px solid {{ $m["success"] }};
    border-top: 8px solid {{ $m["success"] }};
}

.button-red,
.button-error {
    color: {{ $m["on_danger"] }};
    background-color: {{ $m["danger"] }};
    border-bottom: 8px solid {{ $m["danger"] }};
    border-left: 18px solid {{ $m["danger"] }};
    border-right: 18px solid {{ $m["danger"] }};
    border-top: 8px solid {{ $m["danger"] }};
}

/* Panels */

.panel {
    border-left: {{ $m["primary"] }} solid 4px;
    margin: 21px 0;
}

.panel-content {
    background-color: {{ $m["quote"] }};
    color: {{ $m["muted"] }};
    padding: 16px;
}

.panel-content p {
    color: {{ $m["muted"] }};
}

.panel-item {
    padding: 0;
}

.panel-item p:last-of-type {
    margin-bottom: 0;
    padding-bottom: 0;
}

/* Utilities */

.break-all {
    word-break: break-all;
}
