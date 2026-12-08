/* =====================================================================
   md.js — 마크다운 → HTML 변환 (일반 사이트와 관리자 페이지 공용)

   공지 내용, 자주 묻는 질문의 답변, 고객의 소리 답변은 마크다운으로 저장한다.
   DB 에는 쓴 글이 그대로(원문) 들어가고, 화면에 그릴 때 이 함수로 바꾼다.

   안전: 먼저 전체를 HTML 이스케이프한 뒤에 정해진 문법만 태그로 바꾼다.
         글에 적힌 <script> 같은 HTML 은 태그가 되지 않고 글자로 보인다.
         링크는 http:// 와 https:// 로 시작하는 주소만 건다.

   지원 문법:
     # 제목 / ## 작은 제목 / ### 더 작은 제목
     **굵게**  *기울임*  ~~취소선~~  `코드`
     - 목록    1. 번호 목록    > 인용    --- (가로줄)
     [글자](https://주소)
     ``` 로 감싼 여러 줄 코드
     빈 줄 = 문단 나눔, 줄바꿈 = 줄바꿈 그대로
   ===================================================================== */
(function (root) {
  'use strict';

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* 한 줄 안의 문법. 받는 글은 이미 이스케이프된 상태다. */
  function inline(t) {
    var codes = [];
    t = t.replace(/`([^`\n]+)`/g, function (_, c) { codes.push(c); return '\u0000' + (codes.length - 1) + '\u0000'; });
    t = t.replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    t = t.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
    t = t.replace(/(^|[^*])\*([^*\s][^*\n]*)\*/g, '$1<em>$2</em>');
    t = t.replace(/~~([^~\n]+)~~/g, '<del>$1</del>');
    return t.replace(/\u0000(\d+)\u0000/g, function (_, i) { return '<code>' + codes[+i] + '</code>'; });
  }
  function line(s) { return inline(esc(s)); }

  function render(src) {
    var lines = String(src == null ? '' : src).replace(/\r\n?/g, '\n').split('\n');
    var out = [], para = [], i = 0, m, buf;
    function flush() {
      if (para.length) { out.push('<p>' + para.map(line).join('<br>') + '</p>'); para = []; }
    }
    function take(re) {                       /* re 에 맞는 줄을 이어서 모은다(앞의 표시는 뗀다) */
      var got = [];
      while (i < lines.length && re.test(lines[i])) { got.push(lines[i].replace(re, '')); i++; }
      return got;
    }
    while (i < lines.length) {
      var l = lines[i];
      if (/^```/.test(l)) {
        flush(); buf = []; i++;
        while (i < lines.length && !/^```/.test(lines[i])) { buf.push(lines[i]); i++; }
        i++;
        out.push('<pre><code>' + esc(buf.join('\n')) + '</code></pre>');
      } else if (/^\s*$/.test(l)) {
        flush(); i++;
      } else if ((m = /^(#{1,3})\s+(.+)$/.exec(l))) {
        /* 화면에 이미 큰 제목이 있으므로 # 는 h3 부터 시작한다 */
        flush(); out.push('<h' + (m[1].length + 2) + '>' + line(m[2]) + '</h' + (m[1].length + 2) + '>'); i++;
      } else if (/^(-{3,}|\*{3,})\s*$/.test(l)) {
        flush(); out.push('<hr>'); i++;
      } else if (/^>\s?/.test(l)) {
        flush(); out.push('<blockquote>' + take(/^>\s?/).map(line).join('<br>') + '</blockquote>');
      } else if (/^\s*[-*]\s+/.test(l)) {
        flush(); out.push('<ul>' + take(/^\s*[-*]\s+/).map(function (x) { return '<li>' + line(x) + '</li>'; }).join('') + '</ul>');
      } else if (/^\s*\d+[.)]\s+/.test(l)) {
        flush(); out.push('<ol>' + take(/^\s*\d+[.)]\s+/).map(function (x) { return '<li>' + line(x) + '</li>'; }).join('') + '</ol>');
      } else {
        para.push(l); i++;
      }
    }
    flush();
    return out.join('');
  }

  root.hbMarkdown = render;
})(window);
