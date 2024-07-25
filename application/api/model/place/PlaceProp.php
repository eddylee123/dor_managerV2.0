<?php

namespace app\api\model\place;

use think\Model;

/**
 * Class PlaceProp
 * @package app\api\model\place
 */
class PlaceProp Extends Model
{

    // 表名
    protected $name = 'place_prop';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    // 追加属性
    protected $append = [
    ];

    //字段标签
    const SHOW_ROOM = 'ROOM_INFO';

    public function getConf($field)
    {
        $rs = $this->where("FIELD_NAME", $field)->value("FIELD_VALUE");
        return !empty($rs) ? json_decode($rs, true) : [];
    }

    public function saveRoomProp($roomNo, $paramProp)
    {
        $propData = [
            'SHOW_NAME' => self::SHOW_ROOM,
            'FIELD_NAME' => $roomNo,
            'FIELD_VALUE' =>json_encode($paramProp),
        ];

        $prop = $this->where('FIELD_NAME', $roomNo)->find();
        if (!empty($prop)) {
            $propData['ID'] = $prop['ID'];
            return $prop->save($propData);
        } else {
            return $this->save($propData);
        }


    }
}
