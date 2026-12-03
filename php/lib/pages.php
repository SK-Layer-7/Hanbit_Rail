<?php
// =====================================================================
// lib/pages.php — 화면 주소 표 (화면 이름 → URL 경로)
//
// 예전에는 모든 화면이 '/' 한 주소에서 '#book' 같은 해시로 바뀌어서
// 서버·WAF·Splunk 로그에 어떤 화면을 봤는지 남지 않았다.
// 지금은 화면마다 분류(카테고리)별 실제 주소가 있고, 화면을 옮길 때마다
// 서버로 GET 요청이 간다.
//
//   - 왼쪽 키는 hanbit_index.html 안에서 쓰는 화면 이름(PG 의 키)이다.
//   - 이 표는 index.php 가 주소를 확인할 때 쓰고, 같은 표를 화면(JS)에도
//     내려준다(window.HB.pages). 주소를 바꾸려면 여기 한 곳만 고친다.
//   - HB_PAGE_DETAIL 에 있는 화면만 뒤에 한 칸을 더 받는다.
//     예) /customer/notice/3, /station/info/서울
// =====================================================================
declare(strict_types=1);

const HB_PAGES = [
    'home' => '/',

    // ---- 승차권 (/ticket) ----
    'book'             => '/ticket/book',
    'search'           => '/ticket/search',
    'seat'             => '/ticket/seat',
    'pay'              => '/ticket/pay',
    'done'             => '/ticket/done',
    'myticket'         => '/ticket/my',
    'reserved'         => '/ticket/reserved',
    'history'          => '/ticket/history',
    'discount-items'   => '/ticket/discount-items',
    'discounts'        => '/ticket/discounts',
    'timetable'        => '/ticket/timetable',
    'airport-bus'      => '/ticket/airport-bus',
    'refund'           => '/ticket/refund',
    'refund-station'   => '/ticket/refund/station',
    'refund-phone'     => '/ticket/refund/phone',
    'refund-cash'      => '/ticket/refund/cash',

    // ---- 비회원서비스 (/guest) ----
    'guest-ticket'     => '/guest/ticket',
    'guest-history'    => '/guest/history',
    'delay-refund'     => '/guest/delay-refund',
    'ext-receipt'      => '/guest/ext-receipt',

    // ---- 이용안내 (/guide) ----
    'faq'              => '/guide/faq',
    'guide-ticket'     => '/guide/ticket',
    'guide-cart'       => '/guide/cart',
    'guide-delay'      => '/guide/delay',
    'guide-coupon'     => '/guide/coupon',
    'guide-surcharge'  => '/guide/surcharge',
    'guide-souvenir'   => '/guide/souvenir',

    // ---- 철도역 (/station) ----
    'stations'         => '/station/info',
    'lines'            => '/station/lines',
    'station-facility' => '/station/facility',
    'meeting-room'     => '/station/meeting-room',
    'city-terminal'    => '/station/city-terminal',
    'partner-discount' => '/station/partner-discount',

    // ---- 열차 (/train) ----
    'seatmap'          => '/train/seatmap',
    'train-facility'   => '/train/facility',
    'etiquette'        => '/train/etiquette',
    'train-service'    => '/train/service',
    'carry'            => '/train/carry',

    // ---- 고객서비스 (/customer) ----
    'cs'               => '/customer',
    'notice'           => '/customer/notice',
    'voc'              => '/customer/voc',
    'callcenter'       => '/customer/callcenter',
    'idea'             => '/customer/idea',
    'lost'             => '/customer/lost',
    'lost-guide'       => '/customer/lost-guide',
    'accessibility'    => '/customer/accessibility',
    'metro'            => '/customer/metro',
    'delay-cert'       => '/customer/delay-cert',
    'pass-card'        => '/customer/pass-card',
    'crime-guide'      => '/customer/crime-guide',
    'macro-report'     => '/customer/macro-report',
    'safety-report'    => '/customer/safety-report',
    'ads'              => '/customer/ads',

    // ---- 철도회원 (/member) ----
    'login'            => '/member/login',
    'signup'           => '/member/signup',
    'member-intro'     => '/member/intro',
    'member-partner'   => '/member/partner',
    'mileage'          => '/member/mileage',
    'donate'           => '/member/donate',
    'deposit-refund'   => '/member/deposit-refund',

    // ---- 마이페이지 (/mypage, 로그인 필요) ----
    'mypage'           => '/mypage',
    'cart'             => '/mypage/cart',
    'member-edit'      => '/mypage/edit',
    'pw-change'        => '/mypage/password',
    'withdraw'         => '/mypage/withdraw',
    'staff-voc'        => '/mypage/staff-voc',

    // ---- 회사·여행 (/about, /travel) ----
    'about'            => '/about',
    'biz'              => '/about/biz',
    'travel'           => '/travel',

    // ---- 약관·정책 (/policy) ----
    'terms'            => '/policy/terms',
    'transport-terms'  => '/policy/transport-terms',
    'privacy'          => '/policy/privacy',
    'email-policy'     => '/policy/email',
    'copyright'        => '/policy/copyright',
    'browsers'         => '/policy/browsers',
];

// 주소 뒤에 대상(글 번호, 역 이름 등)을 한 칸 더 받는 화면.
const HB_PAGE_DETAIL = ['notice', 'faq', 'stations', 'lost', 'travel', 'staff-voc'];

/**
 * 요청 경로가 어느 화면인지 찾는다.
 * @return array{0:string,1:string}|null  [화면 이름, 대상] — 없는 주소면 null
 */
function hb_page_match(string $reqPath): ?array {
    $p = rtrim($reqPath, '/');
    if ($p === '') {
        $p = '/';
    }
    $id = array_search($p, HB_PAGES, true);
    if ($id !== false) {
        return [$id, ''];
    }
    $cut = strrpos($p, '/');
    if ($cut === false || $cut === 0) {
        return null;
    }
    $id = array_search(substr($p, 0, $cut), HB_PAGES, true);
    $arg = substr($p, $cut + 1);
    if ($id !== false && $arg !== '' && in_array($id, HB_PAGE_DETAIL, true)) {
        return [$id, $arg];
    }
    return null;
}

// ---------------------------------------------------------------------
// 예전 API 주소 → 새 주소 (첫 칸 기준)
//   /api/login → /api/auth/login 처럼 분류별로 옮기면서, 예전 주소로 만든
//   공격 시나리오·탐지 규칙이 바로 깨지지 않게 당분간 같이 받는다.
//   팀에서 새 주소로 다 옮기면 이 표를 비우면 된다(index.php 는 그대로).
// ---------------------------------------------------------------------
const HB_API_LEGACY = [
    'signup'       => 'auth/signup',
    'login'        => 'auth/login',
    'logout'       => 'auth/logout',
    'me'           => 'member/me',
    'mileage'      => 'member/mileage',
    'cart'         => 'member/cart',
    'search'       => 'ticket/search',
    'seats'        => 'ticket/seats',
    'pay'          => 'ticket/pay',
    'reservations' => 'ticket/reservations',
    'guest-ticket' => 'guest/ticket',
    'form'         => 'customer/forms',
    'forms'        => 'customer/forms',
    'notices'      => 'content/notices',
    'faqs'         => 'content/faqs',
    'view'         => 'content/view',
];

/** 예전 API 경로("/login")면 새 경로("/auth/login")를, 아니면 null 을 돌려준다. */
function hb_api_legacy(string $apiPath): ?string {
    $rest = ltrim($apiPath, '/');
    $cut = strpos($rest, '/');
    $head = $cut === false ? $rest : substr($rest, 0, $cut);
    if (!array_key_exists($head, HB_API_LEGACY)) {
        return null;
    }
    return '/' . HB_API_LEGACY[$head] . ($cut === false ? '' : substr($rest, $cut));
}
