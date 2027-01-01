<?php
declare(strict_types=1);

namespace Miao;

use MaxMind\Db\Reader;

/** DB-IP City Lite is optional and is stored outside the deployment and web roots.
 * Only an explicit administrator update contacts DB-IP. Lookups are always local. */
final class GeoDatabase
{
    private const INDEX = 'https://db-ip.com/db/download/ip-to-city-lite';
    private const TARGET = '/dbip-city-lite.mmdb';
    private const PROVINCES = [
        'anhui'=>'安徽', 'beijing'=>'北京', 'chongqing'=>'重庆', 'fujian'=>'福建', 'gansu'=>'甘肃',
        'guangdong'=>'广东', 'guangxi'=>'广西', 'guizhou'=>'贵州', 'hainan'=>'海南', 'hebei'=>'河北',
        'heilongjiang'=>'黑龙江', 'henan'=>'河南', 'hubei'=>'湖北', 'hunan'=>'湖南', 'jiangsu'=>'江苏',
        'jiangxi'=>'江西', 'jilin'=>'吉林', 'liaoning'=>'辽宁', 'inner mongolia'=>'内蒙古', 'nei mongol'=>'内蒙古',
        'ningxia'=>'宁夏', 'qinghai'=>'青海', 'shaanxi'=>'陕西', 'shandong'=>'山东', 'shanghai'=>'上海',
        'shanxi'=>'山西', 'sichuan'=>'四川', 'tianjin'=>'天津', 'tibet'=>'西藏', 'xizang'=>'西藏',
        'xinjiang'=>'新疆', 'yunnan'=>'云南', 'zhejiang'=>'浙江', 'hong kong'=>'香港', 'macau'=>'澳门',
        'macao'=>'澳门', 'taiwan'=>'台湾',
    ];

    public function __construct(private readonly Database $db) {}

    /** Keep a country code and at most a first-level subdivision. Never persist city or coordinates. */
    public static function region(array $record): array
    {
        $country = $record['country']['iso_code'] ?? '';
        if (!is_string($country) || !preg_match('/^[A-Z]{2}$/D',$country)) {
            return ['ZZ',''];
        }
        $names = $record['subdivisions'][0]['names'] ?? [];
        $name = $names['zh-CN'] ?? $names['en'] ?? '';
        if (!is_string($name) || !mb_check_encoding($name,'UTF-8') || preg_match('/\p{C}/u',$name)) {
            return [$country,''];
        }
        $name = trim(mb_substr($name,0,70));
        if ($country==='CN') {
            $normalized = strtolower(str_replace(["'","’"],'',$name));
            foreach (self::PROVINCES as $key=>$province) {
                if ($normalized===$key || str_starts_with($normalized,$key.' ')) {
                    $name = $province;
                    break;
                }
            }
        }
        return [$country,$name];
    }

    public function lookup(string $address): array
    {
        if (!filter_var($address,FILTER_VALIDATE_IP)) {
            return ['ZZ',''];
        }
        if (!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['XX',''];
        }
        $file = $this->db->dir.self::TARGET;
        if (is_file($file) && !is_link($file)) {
            try {
                $reader = new Reader($file);
                try {
                    return self::region($reader->get($address) ?? []);
                } finally {
                    $reader->close();
                }
            } catch (\Throwable) {
                // A damaged or incompatible optional database cannot interrupt page counts.
            }
        }
        return ['ZZ',''];
    }

    private static function version(string $file): ?string
    {
        if (!is_file($file) || is_link($file)) {
            return null;
        }
        try {
            $reader = new Reader($file);
            try {
                $meta = $reader->metadata();
                if ($meta->databaseType==='DBIP-City-Lite' && $meta->ipVersion===6 && $meta->buildEpoch>0) {
                    return gmdate('Y-m',$meta->buildEpoch);
                }
            } finally {
                $reader->close();
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }

    public function status(): array
    {
        return self::inspect($this->db->dir);
    }

    public static function inspect(string $directory): array
    {
        $file = $directory.self::TARGET;
        return ['version'=>self::version($file),'present'=>is_file($file),
            'supported'=>function_exists('curl_init') && function_exists('gzopen')];
    }

    private static function download(string $url, int $max, $file = null): string
    {
        $request = curl_init($url);
        $size = 0;
        $body = '';
        curl_setopt_array($request, [
            CURLOPT_CONNECTTIMEOUT=>7, CURLOPT_TIMEOUT=>$file===null ? 14 : (PHP_SAPI==='cli' ? 240 : 42),
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_FAILONERROR=>true, CURLOPT_MAXFILESIZE=>$max,
            CURLOPT_WRITEFUNCTION=>static function ($ch,string $chunk) use (&$body,&$size,$max,$file) {
                $size += strlen($chunk);
                if ($size>$max) {
                    return 0;
                }
                if ($file!==null) {
                    return fwrite($file,$chunk) ?: 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (!curl_exec($request) || curl_getinfo($request,CURLINFO_RESPONSE_CODE)!==200) {
            throw new Problem('下载属地库失败。请检查网络及可用空间，或在服务器运行 php bin/blog update-geo。',502);
        }
        return $body;
    }

    /** The provider publishes the uncompressed SHA-1 on the HTTPS download page.
     * Extract only a monthly version and digest, never accept arbitrary download URLs. */
    public static function release(string $html): array
    {
        if (!preg_match('~https://download\.db-ip\.com/free/dbip-city-lite-(20\d\d-(?:0[1-9]|1[012]))\.mmdb\.gz[\'"]~',
            $html,$match,PREG_OFFSET_CAPTURE)) {
            throw new Problem('未找到 DB-IP 的月度 MMDB 版本，已保留原属地库。',502);
        }
        $before = substr($html,0,$match[0][1]);
        if (!preg_match('~SHA1SUM\s*</dt>\s*<dd[^>]*>\s*([0-9a-f]{40})\s*</dd>\s*(?:<[^>]*>\s*){0,4}<a\s+href=[\'"]$~i',
            substr($before,-1024),$hash)) {
            throw new Problem('无法核对属地库的校验值，已保留原属地库。',502);
        }
        return ['version'=>$match[1][0],'sha1'=>strtolower($hash[1])];
    }

    public function update(): array
    {
        if (!$this->status()['supported']) {
            throw new Problem('在线更新需要 PHP 的 cURL 和 zlib 扩展。');
        }
        if (PHP_SAPI!=='cli') {
            $this->db->limit('geo-update',4,3600);
            if (session_status()===PHP_SESSION_ACTIVE) {
                session_write_close();
            }
        }
        $target = $this->db->dir.self::TARGET;
        $lock = @fopen($target.'.lock','c');
        if (!$lock || !flock($lock,LOCK_EX | LOCK_NB)) {
            throw new Problem('无法开始更新，请检查存储权限或稍候再试。',409);
        }
        $temp = $target.'.'.bin2hex(random_bytes(8));
        try {
            $release = self::release(self::download(self::INDEX,1048576));
            $version = $release['version'];
            $current = self::version($target);
            if ($current!==null && ($current>$version || ($current===$version && hash_file('sha1',$target)===$release['sha1']))) {
                return $this->status()+['updated'=>false];
            }
            $archive = @fopen($temp.'.gz','xb');
            if (!$archive) {
                throw new Problem('无法写入属地库，请检查存储权限。');
            }
            try {
                self::download('https://download.db-ip.com/free/dbip-city-lite-'.$version.'.mmdb.gz',134217728,$archive);
            } finally {
                fclose($archive);
            }
            $in = @gzopen($temp.'.gz','rb');
            $out = @fopen($temp,'xb');
            if (!$in || !$out) {
                throw new Problem('无法解压属地库，请检查存储权限和空间。');
            }
            try {
                $size = 0;
                while (!gzeof($in)) {
                    $part = @gzread($in,262144);
                    if ($part===false || ($part==='' && !gzeof($in)) || ($size+=strlen($part))>268435456
                        || fwrite($out,$part)!==strlen($part)) {
                        throw new Problem('属地库解压失败，请检查下载内容和可用空间。');
                    }
                }
            } finally {
                gzclose($in);
                fclose($out);
            }
            if (hash_file('sha1',$temp)!==$release['sha1'] || self::version($temp)!==$version) {
                throw new Problem('属地库校验失败，已保留原文件。',502);
            }
            if (!chmod($temp,0600) || !rename($temp,$target)) {
                throw new Problem('无法替换属地库，请检查存储权限。');
            }
            clearstatcache(true,$target);
            return $this->status()+['updated'=>true];
        } finally {
            @unlink($temp.'.gz');
            @unlink($temp);
            fclose($lock);
        }
    }
}
