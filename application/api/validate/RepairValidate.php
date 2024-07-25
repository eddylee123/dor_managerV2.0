<?php


namespace app\api\validate;


use think\Validate;

class RepairValidate extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'ID'  => 'require|number|max:11',
        'AMOUNT'  => 'require|float|max:11',
        'ROOM_NO'  => 'require|max:20',
        'NAME'  => 'require|max:30',
        'PERSON_ID'  => 'require|max:11',
        'ITEM'  => 'require|max:100',
        'RESULT'  => 'require|max:100',
    ];

    /**
     * 提示消息
     */
    protected $message = [
        'ID.require' => 'ID必须',
        'ID.number'     => 'ID格式错误',
        'ID.max'     => 'ID不能超过11个字符',
        'AMOUNT.require' => '费用必须',
        'AMOUNT.float'     => '费用格式错误',
        'AMOUNT.max'     => '费用不能超过11个字符',
        'ROOM_NO.require' => '房间号必须',
        'ROOM_NO.max'     => '房间号不能超过20个字符',
        'NAME.require' => '姓名必须',
        'NAME.max'     => '姓名不能超过30个字符',
        'PERSON_ID.require' => '工号必须',
        'PERSON_ID.max'     => '工号不能超过11个字符',
        'ITEM.require' => '事项必须',
        'ITEM.max'     => '事项不能超过11个字符',
        'RESULT.require' => '结果必须',
        'RESULT.max'     => '结果不能超过11个字符',
    ];

    /**
     * 字段描述
     */
    protected $field = [
    ];

    /**
     * 验证场景
     */
    protected $scene = [
        'add' => ['AMOUNT','CHECK_ID','PERSON_ID','ITEM','RESULT'],
        'edit' => ['ID','AMOUNT','CHECK_ID','PERSON_ID','ITEM','RESULT'],
    ];
}