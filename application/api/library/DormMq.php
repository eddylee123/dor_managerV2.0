<?php


namespace app\api\library;


use app\api\service\app_order\OrderService;
use RocketMQ\ConsumeFromWhere;
use RocketMQ\MessageModel;
use RocketMQ\PushConsumer;
use think\Env;
use think\Log;

class DormMq
{
//    const nameserver = '10.254.50.51:9876';
    const instance = 'dorm-sys-checkin';
    const topic = 'checkin-notification';
    const tag = 'checkin';

    public static function nameserver()
    {
        return Env::get('rocketmq.nameserver');
    }
    /**
     * 订阅消费队列
     * DateTime: 2024-03-27 9:40
     */
    public static function consumerPay()
    {
        $consumer = new PushConsumer(self::instance);
        $consumer->setNamesrvAddr(self::nameserver());
        $consumer->subscribe(self::topic, self::tag);
        $consumer->setThreadCount(1);
        $consumer->setMessageModel(MessageModel::CLUSTERING);
        $consumer->setConsumeFromWhere(ConsumeFromWhere::CONSUME_FROM_FIRST_OFFSET);
        $consumer->setCallback(function ($msg) {
            $body = $msg->getMessage()->getBody();
            Log::info($body);
            if (!empty($body)) {
                $rs = OrderService::instance()->saveOrder($body, 'pay');
                return (int)$rs;
            }
        });

        $consumer->start();
//        $consumer->shutdown();
    }
}