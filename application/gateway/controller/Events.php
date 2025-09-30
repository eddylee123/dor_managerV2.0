<?php

namespace app\gateway\controller;



use app\api\service\server\TaskService;
use Workerman\Crontab\Crontab;

class Events
{
    /**
     * 每个进程启动
     * @param $worker
     */
    public static function onWorkerStart($worker)
    {
        //清除过期预约
        $task = new TaskService();
        $crontab1 = new Crontab('0 1 * * *', function () use ($task) {
            $task->clearCheckin();
        });
        $crontab2 = new Crontab('0 0 1 * *', function () use ($task) {
            $task->autoCal('06');
        });
        //电费计算
//        $rs = $task->autoCal('06');
//        logger($rs);
        $crontab1->destroy();
        $crontab2->destroy();
    }

    /**
     * 当客户端连接时触发
     * 如果业务不需此回调可以删除onConnect
     *
     * @param int $client_id 连接id
     */
    public static function onConnect($client_id)
    {
    }

    /**
     * 当客户端发来消息时触发
     * @param int $client_id 连接id
     * @param mixed $reqData 具体消息
     */
    public static function onMessage($client_id, $reqData)
    {
    }


    /**
     * 当连接断开时触发的回调函数
     * @param $client_id
     */
    public static function onClose($client_id)
    {
    }

    /**
     * 当客户端的连接上发生错误时触发
     * @param $connection
     * @param $code
     * @param $msg
     */
    public static function onError($client_id, $code, $msg)
    {
        echo "error $code $msg\n";
    }

    /**
     * 向客户端发送数据
     * @param $device_code
     * @param $reqData
     * @return array
     */
    public static function sendMessage($device_code, $reqData)
    {
    }


}