<?php


namespace app\api\validate;


use think\Validate;

class FeeValidate extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'ID'  => 'require|number|max:11',
        'RECORD_DATA'  => 'require|float|max:11',
    ];

    /**
     * 提示消息
     */
    protected $message = [
        'ID.require' => 'ID必须',
        'ID.number'     => 'ID格式错误',
        'ID.max'     => 'ID不能超过11个字符',
        'RECORD_DATA.require' => '记录值必须',
        'RECORD_DATA.float'     => '记录值格式错误',
        'RECORD_DATA.max'     => '记录值不能超过11个字符',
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
        'multi' => ['ID','RECORD_DATA'],
    ];
}