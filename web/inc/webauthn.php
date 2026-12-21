<?php
/**
 * Minimalistická implementácia WebAuthn (prihlásenie odtlačkom prsta / Windows Hello / Face ID).
 * Bez externých knižníc – podporuje ES256 a RS256, attestation "none".
 */

function b64url_enc(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64url_dec(string $s): string
{
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    return (string)base64_decode($s);
}

/* ---------------- CBOR ---------------- */
final class Cbor
{
    private string $d;
    private int $p = 0;

    public static function decode(string $data, ?int &$consumed = null)
    {
        $c = new self();
        $c->d = $data;
        $v = $c->item();
        $consumed = $c->p;
        return $v;
    }

    private function byte(): int
    {
        if ($this->p >= strlen($this->d)) throw new RuntimeException('CBOR: koniec dát');
        return ord($this->d[$this->p++]);
    }

    private function bytes(int $n): string
    {
        $s = substr($this->d, $this->p, $n);
        if (strlen($s) !== $n) throw new RuntimeException('CBOR: krátke dáta');
        $this->p += $n;
        return $s;
    }

    private function len(int $info): int
    {
        if ($info < 24) return $info;
        if ($info === 24) return $this->byte();
        if ($info === 25) return unpack('n', $this->bytes(2))[1];
        if ($info === 26) return unpack('N', $this->bytes(4))[1];
        if ($info === 27) return unpack('J', $this->bytes(8))[1];
        throw new RuntimeException('CBOR: nepodporovaná dĺžka');
    }

    private function item()
    {
        $b = $this->byte();
        $major = $b >> 5;
        $info = $b & 0x1f;
        switch ($major) {
            case 0: return $this->len($info);
            case 1: return -1 - $this->len($info);
            case 2: return ['_bytes' => $this->bytes($this->len($info))];
            case 3: return $this->bytes($this->len($info));
            case 4:
                $n = $this->len($info); $a = [];
                for ($i = 0; $i < $n; $i++) $a[] = $this->item();
                return $a;
            case 5:
                $n = $this->len($info); $m = [];
                for ($i = 0; $i < $n; $i++) {
                    $k = $this->item();
                    if (is_array($k)) $k = $k['_bytes'] ?? json_encode($k);
                    $m[$k] = $this->item();
                }
                return $m;
            case 6: $this->len($info); return $this->item();
            case 7:
                if ($info === 20) return false;
                if ($info === 21) return true;
                if ($info === 22 || $info === 23) return null;
                if ($info === 25) { $this->bytes(2); return 0.0; }
                if ($info === 26) return unpack('G', $this->bytes(4))[1];
                if ($info === 27) return unpack('E', $this->bytes(8))[1];
                return null;
        }
        throw new RuntimeException('CBOR: neznámy typ');
    }
}

/* ---------------- DER / COSE ---------------- */
function der_len(int $n): string
{
    if ($n < 128) return chr($n);
    $s = '';
    while ($n > 0) { $s = chr($n & 0xff) . $s; $n >>= 8; }
    return chr(0x80 | strlen($s)) . $s;
}

function der_int(string $bin): string
{
    $bin = ltrim($bin, "\x00");
    if ($bin === '' || (ord($bin[0]) & 0x80)) $bin = "\x00" . $bin;
    return "\x02" . der_len(strlen($bin)) . $bin;
}

function der_seq(string $c): string
{
    return "\x30" . der_len(strlen($c)) . $c;
}

function cose_to_pem(array $cose): string
{
    $kty = $cose[1] ?? null;
    if ($kty === 2) { // EC2, P-256
        $x = $cose[-2]['_bytes'] ?? '';
        $y = $cose[-3]['_bytes'] ?? '';
        if (strlen($x) !== 32 || strlen($y) !== 32) throw new RuntimeException('Neplatný EC kľúč');
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
    } elseif ($kty === 3) { // RSA
        $n = $cose[-1]['_bytes'] ?? '';
        $e = $cose[-2]['_bytes'] ?? '';
        $rsaKey = der_seq(der_int($n) . der_int($e));
        $algId = der_seq("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00");
        $bitStr = "\x03" . der_len(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
        $der = der_seq($algId . $bitStr);
    } else {
        throw new RuntimeException('Nepodporovaný typ kľúča');
    }
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/* ---------------- WebAuthn ---------------- */
function wa_rp_id(): string
{
    return (string)parse_url(base_url(), PHP_URL_HOST);
}

function wa_origin(): string
{
    $p = parse_url(base_url());
    return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
}

function wa_new_challenge(string $purpose): string
{
    $c = random_bytes(32);
    sess_set('wa_' . $purpose, ['c' => b64url_enc($c), 't' => time()]);
    return b64url_enc($c);
}

function wa_check_client_data(string $clientDataJSON, string $type, string $purpose): void
{
    $cd = json_decode($clientDataJSON, true);
    if (!is_array($cd)) throw new RuntimeException('Neplatné clientData');
    $saved = sess('wa_' . $purpose);
    sess_set('wa_' . $purpose, null);
    if (!$saved || time() - $saved['t'] > 300) throw new RuntimeException('Výzva vypršala, skús znova.');
    if (($cd['type'] ?? '') !== $type) throw new RuntimeException('Nesprávny typ operácie');
    if (!hash_equals($saved['c'], (string)($cd['challenge'] ?? ''))) throw new RuntimeException('Nesprávna výzva');
    $origin = (string)($cd['origin'] ?? '');
    $ok = $origin === wa_origin();
    if (!$ok) throw new RuntimeException('Nesprávny pôvod (origin): ' . $origin);
}

function wa_parse_auth_data(string $ad): array
{
    if (strlen($ad) < 37) throw new RuntimeException('Krátke authData');
    $r = [
        'rpIdHash' => substr($ad, 0, 32),
        'flags' => ord($ad[32]),
        'signCount' => unpack('N', substr($ad, 33, 4))[1],
    ];
    if (!hash_equals(hash('sha256', wa_rp_id(), true), $r['rpIdHash'])) throw new RuntimeException('Nesprávne RP ID');
    if (!($r['flags'] & 0x01)) throw new RuntimeException('Používateľ nebol prítomný');
    // odtlačok prsta / PIN zariadenia musí byť naozaj overený (UV), nie iba dotyk kľúča
    if (!($r['flags'] & 0x04)) throw new RuntimeException('Zariadenie neoverilo používateľa (odtlačok prsta / PIN).');
    if ($r['flags'] & 0x40) { // attested credential data
        $credLen = unpack('n', substr($ad, 53, 2))[1];
        $r['credentialId'] = substr($ad, 55, $credLen);
        $r['cose'] = Cbor::decode(substr($ad, 55 + $credLen));
    }
    return $r;
}

function wa_register_options(array $user): array
{
    $exclude = [];
    foreach (q('SELECT credential_id FROM ' . t('webauthn_credentials') . ' WHERE user_id=?', [$user['id']])->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $exclude[] = ['type' => 'public-key', 'id' => $cid];
    }
    return [
        'challenge' => wa_new_challenge('reg'),
        'rp' => ['name' => 'Firesport', 'id' => wa_rp_id()],
        'user' => ['id' => b64url_enc('fs3-' . $user['id']), 'name' => $user['username'], 'displayName' => $user['name'] ?: $user['username']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'timeout' => 60000,
        'attestation' => 'none',
        'authenticatorSelection' => ['authenticatorAttachment' => 'platform', 'userVerification' => 'required', 'residentKey' => 'preferred', 'requireResidentKey' => false],
        'excludeCredentials' => $exclude,
    ];
}

function wa_register_verify(array $user, array $in, string $name): void
{
    $clientDataJSON = b64url_dec($in['clientDataJSON'] ?? '');
    wa_check_client_data($clientDataJSON, 'webauthn.create', 'reg');
    $att = Cbor::decode(b64url_dec($in['attestationObject'] ?? ''));
    $authData = $att['authData']['_bytes'] ?? null;
    if (!$authData) throw new RuntimeException('Chýba authData');
    $ad = wa_parse_auth_data($authData);
    if (empty($ad['credentialId'])) throw new RuntimeException('Chýba kľúč');
    $pem = cose_to_pem($ad['cose']);
    q('INSERT INTO ' . t('webauthn_credentials') . ' (user_id, credential_id, public_key, sign_count, name) VALUES (?,?,?,?,?)',
        [$user['id'], b64url_enc($ad['credentialId']), $pem, $ad['signCount'], mb_substr($name, 0, 120)]);
}

function wa_login_options(?string $username): array
{
    $allow = [];
    if ($username) {
        $rows = q('SELECT c.credential_id FROM ' . t('webauthn_credentials') . ' c JOIN ' . t('users') . ' u ON u.id=c.user_id WHERE u.username=? AND u.active=1', [$username])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $cid) $allow[] = ['type' => 'public-key', 'id' => $cid];
    }
    return [
        'challenge' => wa_new_challenge('login'),
        'rpId' => wa_rp_id(),
        'timeout' => 60000,
        'userVerification' => 'required',
        'allowCredentials' => $allow,
    ];
}

/** Overí prihlásenie, vráti user_id */
function wa_login_verify(array $in): int
{
    $credId = (string)($in['id'] ?? '');
    $cred = q('SELECT * FROM ' . t('webauthn_credentials') . ' WHERE credential_id=?', [$credId])->fetch();
    if (!$cred) throw new RuntimeException('Neznámy odtlačok / kľúč. Najprv ho zaregistruj v profile.');
    $clientDataJSON = b64url_dec($in['clientDataJSON'] ?? '');
    wa_check_client_data($clientDataJSON, 'webauthn.get', 'login');
    $authData = b64url_dec($in['authenticatorData'] ?? '');
    $ad = wa_parse_auth_data($authData);
    $sig = b64url_dec($in['signature'] ?? '');
    $ok = openssl_verify($authData . hash('sha256', $clientDataJSON, true), $sig, $cred['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new RuntimeException('Neplatný podpis');
    if ($ad['signCount'] > 0 && $ad['signCount'] <= (int)$cred['sign_count']) throw new RuntimeException('Podozrivé počítadlo podpisov');
    q('UPDATE ' . t('webauthn_credentials') . ' SET sign_count=?, last_used=NOW() WHERE id=?', [$ad['signCount'], $cred['id']]);
    return (int)$cred['user_id'];
}
