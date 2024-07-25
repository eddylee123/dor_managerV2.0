<?php
namespace app\api\model\app_order;

use think\Model;

class OrderMain extends Model
{
    protected $connection = 'app_order';
    // 表名
    protected $table = 'ord_order_main';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_DATE';
    protected $updateTime = 'UPDATE_DATE';
    
}