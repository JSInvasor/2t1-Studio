<?php
// ============================================================
// LUA OBFUSCATOR — Multi-Layer Polymorphic Protection Engine
// ============================================================
//
// Her çağrıda tamamen farklı çıktı üreten 4 katmanlı şifreleme:
//   Katman 1: XOR (Anahtar 1)
//   Katman 2: Caesar Rotasyonu (Byte kaydırma)
//   Katman 3: XOR (Anahtar 2)
//   Katman 4: S-Box Substitution (256-byte rastgele permütasyon)
//
// Ek korumalar:
//   • Polimorfik değişken isimleri (her çağrıda farklı)
//   • Bütünlük doğrulama (checksum — veri değiştirilirse çalışmaz)
//   • Opaque predicate'ler (statik analizi yanıltır)
//   • Junk code (sahte kodlar — reverse engineering'i yavaşlatır)
//   • Bellek temizleme (şifre çözüldükten sonra tüm veriler silinir)
// ============================================================

class LuaObfuscator {

    private $usedNames = [];

    // ─── Benzersiz rastgele Lua değişken adı üret ───
    private function rvar() {
        do {
            $name = '_' . bin2hex(random_bytes(4));
        } while (in_array($name, $this->usedNames));
        $this->usedNames[] = $name;
        return $name;
    }

    // ─── Rastgele S-Box (substitution tablosu) ve tersi oluştur ───
    // Fisher-Yates shuffle ile 0-255 arasında rastgele permütasyon.
    // Tersini de hesaplar (şifre çözmek için).
    private function generateSBox() {
        $sbox = range(0, 255);
        for ($i = 255; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $sbox[$i];
            $sbox[$i] = $sbox[$j];
            $sbox[$j] = $tmp;
        }
        $inverse = array_fill(0, 256, 0);
        for ($i = 0; $i < 256; $i++) {
            $inverse[$sbox[$i]] = $i;
        }
        return [$sbox, $inverse];
    }

    // ─── 4 katmanlı şifreleme ───
    private function encryptPayload($source) {
        $bytes = array_map('ord', str_split($source));
        $len = count($bytes);

        $xorKey1 = random_int(1, 254);
        $rotKey  = random_int(1, 254);
        $xorKey2 = random_int(1, 254);
        list($sbox, $inverse) = $this->generateSBox();

        // Katman 1: XOR
        for ($i = 0; $i < $len; $i++) {
            $bytes[$i] ^= $xorKey1;
        }
        // Katman 2: Caesar rotasyonu (toplama)
        for ($i = 0; $i < $len; $i++) {
            $bytes[$i] = ($bytes[$i] + $rotKey) & 0xFF;
        }
        // Katman 3: XOR (ikinci anahtar)
        for ($i = 0; $i < $len; $i++) {
            $bytes[$i] ^= $xorKey2;
        }
        // Katman 4: S-Box substitution
        for ($i = 0; $i < $len; $i++) {
            $bytes[$i] = $sbox[$bytes[$i]];
        }

        return [
            'data'       => $bytes,
            'xorKey1'    => $xorKey1,
            'rotKey'     => $rotKey,
            'xorKey2'    => $xorKey2,
            'inverseSbox'=> $inverse,
        ];
    }

    // ─── Toplamsal checksum (31-bit, Lua number güvenli) ───
    private function checksum($bytes) {
        $sum = 0;
        foreach ($bytes as $b) {
            $sum = ($sum + $b) & 0x7FFFFFFF;
        }
        return $sum;
    }

    // ─── Syntaktik olarak geçerli sahte Lua kodu üret ───
    private function junk($count = 3) {
        $out = '';
        for ($i = 0; $i < $count; $i++) {
            $v = '_' . bin2hex(random_bytes(3));
            $type = random_int(0, 5);
            if ($type === 0) {
                $out .= "local $v=" . random_int(100, 99999) . ";";
            } elseif ($type === 1) {
                $a = random_int(1, 255);
                $b = random_int(1, 255);
                $out .= "local $v=bit32.bxor($a,$b);";
            } elseif ($type === 2) {
                $out .= "local $v=(function()return nil end)();";
            } elseif ($type === 3) {
                $lo = random_int(200, 999);
                $hi = random_int(1, 100);
                $out .= "if $hi>$lo then local $v=0 end;";
            } elseif ($type === 4) {
                $out .= "local $v=string.rep('',0);";
            } else {
                $a = random_int(10, 200);
                $out .= "local $v=bit32.band($a,255);";
            }
        }
        return $out;
    }

    // ─── Her zaman TRUE olan koşul (statik analizi yanıltır) ───
    private function opaqueTrue() {
        $a = random_int(50, 200);
        $b = $a + random_int(1, 100);
        $type = random_int(0, 3);
        if ($type === 0) return "$a<$b";
        if ($type === 1) return "type('')=='string'";
        if ($type === 2) return "bit32.bxor($a,$a)==0";
        return "($a+$b)>0";
    }

    // ─── Her zaman FALSE olan koşul ───
    private function opaqueFalse() {
        $a = random_int(50, 200);
        $b = $a + random_int(1, 100);
        $type = random_int(0, 2);
        if ($type === 0) return "$b<$a";
        if ($type === 1) return "type(0)=='string'";
        return "bit32.bxor($a,$a)~=0";
    }

    // ─── Sahte şifre çözme bloğu (asla çalışmaz, analizi karıştırır) ───
    private function fakeDecryptBlock($vData, $vExec) {
        $fv1 = '_' . bin2hex(random_bytes(3));
        $fv2 = '_' . bin2hex(random_bytes(3));
        $fv3 = '_' . bin2hex(random_bytes(3));
        $fakeKey = random_int(1, 254);
        $cond = $this->opaqueFalse();
        return "if $cond then "
             . "local $fv1={} "
             . "for $fv2=1,#$vData do "
             . "$fv1[$fv2]=string.char(bit32.bxor($vData[$fv2],$fakeKey)) "
             . "end "
             . "local $fv3=$vExec(table.concat($fv1)) "
             . "if $fv3 then $fv3() end "
             . "end\n";
    }

    // ════════════════════════════════════════
    //  ANA OBFUSCATION FONKSİYONU
    // ════════════════════════════════════════
    public function obfuscate($source) {
        $this->usedNames = [];

        if (strlen($source) === 0) return '';

        // Kaynak kodu şifrele
        $enc = $this->encryptPayload($source);
        $checksum = $this->checksum($enc['data']);

        // Tüm değişken isimlerini önceden üret (çakışma olmaz)
        $vData   = $this->rvar();
        $vOut    = $this->rvar();
        $vIdx    = $this->rvar();
        $vTmp    = $this->rvar();
        $vChr    = $this->rvar();
        $vXor    = $this->rvar();
        $vBand   = $this->rvar();
        $vCat    = $this->rvar();
        $vExec   = $this->rvar();
        $vSbox   = $this->rvar();
        $vStr    = $this->rvar();
        $vFn     = $this->rvar();
        $vSum    = $this->rvar();

        // Veri dizilerini serialize et
        $dataStr = implode(',', $enc['data']);
        $sboxStr = implode(',', $enc['inverseSbox']);

        // Lua çıktısını inşa et
        $lua  = "do\n";

        // ── Giriş junk kodu ──
        $lua .= $this->junk(random_int(2, 4)) . "\n";

        // ── Opaque predicate ile gerçek kodu sar (her zaman çalışır) ──
        $lua .= "if " . $this->opaqueTrue() . " then\n";

        // ── Standart kütüphane referansları ──
        $lua .= "local $vChr=string.char\n";
        $lua .= "local $vXor=bit32.bxor\n";
        $lua .= "local $vBand=bit32.band\n";
        $lua .= "local $vCat=table.concat\n";
        $lua .= "local $vExec=loadstring\n";

        $lua .= $this->junk(random_int(2, 3)) . "\n";

        // ── Ters S-Box tablosu (256 giriş) ──
        $lua .= "local $vSbox={" . $sboxStr . "}\n";

        // ── Şifrelenmiş veri ──
        $lua .= "local $vData={" . $dataStr . "}\n";

        $lua .= $this->junk(random_int(1, 3)) . "\n";

        // ── Sahte şifre çözme bloğu #1 (asla çalışmaz) ──
        $lua .= $this->fakeDecryptBlock($vData, $vExec);

        // ── Bütünlük doğrulama (checksum) ──
        $lua .= "local $vSum=0\n";
        $lua .= "for $vIdx=1,#$vData do $vSum=$vBand($vSum+$vData[$vIdx],2147483647) end\n";
        $lua .= "if $vSum~=$checksum then return end\n";

        // ── Dead code (hiçbir zaman çalışmaz ama analizi karıştırır) ──
        $lua .= "if " . $this->opaqueFalse() . " then $vExec=nil end\n";

        $lua .= $this->junk(random_int(2, 3)) . "\n";

        // ── 4 katmanlı şifre çözme döngüsü ──
        $lua .= "local $vOut={}\n";
        $lua .= "for $vIdx=1,#$vData do\n";
        $lua .= "local $vTmp=$vData[$vIdx]\n";
        $lua .= $vTmp . '=' . $vSbox . '[' . $vTmp . "+1]\n";          // Ters S-Box (concat: PHP can't interpolate $arr[expr])
        $lua .= "$vTmp=$vXor($vTmp," . $enc['xorKey2'] . ")\n";        // Ters XOR 2
        $lua .= "$vTmp=$vBand($vTmp-" . $enc['rotKey'] . ",255)\n";    // Ters rotasyon
        $lua .= "$vTmp=$vXor($vTmp," . $enc['xorKey1'] . ")\n";        // Ters XOR 1
        $lua .= "$vOut[$vIdx]=$vChr($vTmp)\n";
        $lua .= "end\n";

        $lua .= $this->junk(random_int(1, 3)) . "\n";

        // ── Sahte şifre çözme bloğu #2 (asla çalışmaz) ──
        $lua .= $this->fakeDecryptBlock($vData, $vExec);

        // ── String oluştur ve çalıştır ──
        $lua .= "local $vStr=$vCat($vOut)\n";

        // ── Tüm hassas verileri bellekten sil ──
        $lua .= "$vData=nil;$vOut=nil;$vSbox=nil\n";

        // ── Şifresi çözülmüş kodu yükle ve çalıştır ──
        $lua .= "local $vFn=$vExec($vStr)\n";
        $lua .= "$vStr=nil\n";
        $lua .= "if $vFn then $vFn();$vFn=nil end\n";

        // ── Opaque predicate kapanışı ──
        $lua .= "end\n";

        // ── Çıkış junk kodu ──
        $lua .= $this->junk(random_int(2, 4)) . "\n";
        $lua .= "end";

        return $lua;
    }
}
