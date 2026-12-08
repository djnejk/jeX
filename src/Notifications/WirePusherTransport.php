<?php
declare(strict_types=1);
namespace App\Notifications;
final class WirePusherTransport implements Transport
{
    public function __construct(private array $config,private ?HttpClient $http=null){}
    public function send(array $payload):void
    {
        if(!$this->config['enabled'])throw new DeliveryError('PUSH_DISABLED',false);
        if($this->config['endpoint']!=='https://wirepusher.com/send')throw new DeliveryError('PUSH_ENDPOINT_INVALID',false);
        $query=http_build_query(['id'=>$this->config['id'],'title'=>mb_substr((string)($payload['title']??''),0,100),'message'=>mb_substr((string)($payload['message']??''),0,1000),'type'=>$this->config['type']],'','&',PHP_QUERY_RFC3986);
        $response=($this->http??new CurlHttpClient($this->config['ca_file']??null))->get($this->config['endpoint'].'?'.$query,(int)$this->config['timeout']);$body=$response['body'];$code=$response['status'];
        if($body===false){
            $errno=$response['errno']??0;
            // libcurl numbers are stable; PHP builds expose differing aliases for 60/77.
            if(in_array($errno,[60,77],true))throw new DeliveryError('PUSH_TLS_CERTIFICATE_ERROR',false);
            if($errno===CURLE_COULDNT_RESOLVE_HOST)throw new DeliveryError('PUSH_DNS_ERROR');
            if($errno===CURLE_OPERATION_TIMEDOUT)throw new DeliveryError('PUSH_TIMEOUT');
            if($errno===CURLE_COULDNT_CONNECT)throw new DeliveryError('PUSH_CONNECT_ERROR');
            if($errno===CURLE_SSL_CONNECT_ERROR)throw new DeliveryError('PUSH_TLS_HANDSHAKE_ERROR');
            throw new DeliveryError('PUSH_NETWORK_ERROR');
        }
        if($code<200||$code>=300)throw new DeliveryError('PUSH_HTTP_'.$code,$code===429||$code>=500||$code===0);
        if(trim($body)==='')throw new DeliveryError('PUSH_EMPTY_RESPONSE');
    }
}
