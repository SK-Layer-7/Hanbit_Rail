<?php
// =====================================================================
// lib/security.php — werkzeug 호환 비밀번호 해시 (PHP 이식)
//
// 원본(Flask)은 werkzeug.security 의 generate_password_hash /
// check_password_hash 를 쓴다. 저장 포맷:
//     pbkdf2:sha256:<iterations>$<salt>$<hash_hex>
//   예) pbkdf2:sha256:600000$hbSeedSalt2026ab$db93...d98d
//
// PHP 의 password_hash()(bcrypt/argon)와 포맷이 다르므로, 기존 DB 시드와
// 스키마를 그대로 쓰기 위해 werkzeug 포맷을 직접 구현한다.
//   - 해시: hash_pbkdf2(algo, password, salt, iterations) (dklen=digest size)
//   - salt: werkzeug 와 동일한 [A-Za-z0-9] 문자열(그대로 UTF-8 바이트로 사용)
// 이렇게 만들면 PHP 로 생성한 해시도 Python werkzeug 로 검증 가능(상호호환).
// =====================================================================
declare(strict_types=1);

const WERKZEUG_SALT_ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
const WERKZEUG_DEFAULT_ITER  = 600000;   // werkzeug 3.x 의 pbkdf2 기본 반복수
const WERKZEUG_DEFAULT_SALTLEN = 16;      // werkzeug gen_salt 기본 길이

/** werkzeug 와 동일한 알파벳으로 안전한 난수 salt 생성. */
function werkzeug_gen_salt(int $length = WERKZEUG_DEFAULT_SALTLEN): string {
    if ($length <= 0) {
        throw new InvalidArgumentException('salt length must be positive');
    }
    $alphabet = WERKZEUG_SALT_ALPHABET;
    $max = strlen($alphabet) - 1;
    $salt = '';
    for ($i = 0; $i < $length; $i++) {
        $salt .= $alphabet[random_int(0, $max)];
    }
    return $salt;
}

/**
 * werkzeug generate_password_hash 호환.
 * 반환: "pbkdf2:<algo>:<iter>$<salt>$<hash_hex>"
 */
function werkzeug_generate_password_hash(
    string $password,
    string $algo = 'sha256',
    int $iterations = WERKZEUG_DEFAULT_ITER,
    int $saltlen = WERKZEUG_DEFAULT_SALTLEN
): string {
    if (!in_array($algo, hash_algos(), true)) {
        throw new InvalidArgumentException("unsupported hash algo: $algo");
    }
    if ($iterations < 1) {
        throw new InvalidArgumentException('iterations must be >= 1');
    }
    $salt = werkzeug_gen_salt($saltlen);
    // length=0 → 해당 알고리즘의 전체 다이제스트 길이(sha256 → 64 hex). werkzeug dklen 과 일치.
    $hashHex = hash_pbkdf2($algo, $password, $salt, $iterations, 0, false);
    return sprintf('pbkdf2:%s:%d$%s$%s', $algo, $iterations, $salt, $hashHex);
}

/**
 * werkzeug check_password_hash 호환.
 * 저장된 해시 문자열과 평문을 상수시간 비교한다.
 * 해시가 없거나 포맷이 깨졌으면(또는 pbkdf2 가 아니면) 불일치로 본다.
 */
function werkzeug_check_password_hash(?string $stored, ?string $password): bool {
    if ($stored === null || $stored === '' || $password === null) {
        return false;
    }
    // 포맷: method$salt$hash  (method 안에는 ':' 는 있어도 '$' 는 없다)
    $parts = explode('$', $stored);
    if (count($parts) !== 3) {
        return false;
    }
    [$method, $salt, $hashHex] = $parts;
    if ($salt === '' || $hashHex === '') {
        return false;
    }

    $m = explode(':', $method);
    if (($m[0] ?? '') !== 'pbkdf2') {
        return false;                       // pbkdf2 외(scrypt/legacy)는 미지원
    }
    $algo = $m[1] ?? 'sha256';
    $iterations = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : WERKZEUG_DEFAULT_ITER;
    if (!in_array($algo, hash_algos(), true) || $iterations < 1) {
        return false;
    }

    $calc = hash_pbkdf2($algo, $password, $salt, $iterations, 0, false);
    return hash_equals($calc, $hashHex);
}
