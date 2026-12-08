<?php
declare(strict_types=1);
namespace App\Notifications;
final class CurlHttpClient implements HttpClient
{
    public function __construct(private ?string $caFile=null){}
    public function get(string $url,int $timeout):array
    {
        $handle=curl_init($url);
        curl_setopt_array($handle,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
        // PHP/OpenSSL on Windows need not have a configured PEM bundle. Use the OS
        // trust store while retaining peer and hostname verification.
        if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))curl_setopt($handle,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
        if($this->caFile)curl_setopt($handle,CURLOPT_CAINFO,$this->caFile);
        try{$body=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);return ['body'=>$body,'status'=>$status,'errno'=>curl_errno($handle)];}
        finally{curl_close($handle);}
    }
}
