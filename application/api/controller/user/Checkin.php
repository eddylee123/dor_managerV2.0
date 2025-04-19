<?php


namespace app\api\controller\user;


use app\api\controller\BaseController;
use app\api\service\fee\FeeService;
use app\api\service\user\CheckinService;
use app\api\service\user\HandleService;
use app\api\validate\CheckinValidate;

class Checkin extends BaseController
{

    public function __construct()
    {
        parent::_initialize();
    }

    /**
     * 入住统计
     * DateTime: 2024-03-14 10:28
     */
    public function totalCheck()
    {
        $rs = CheckinService::instance()->totalCheck($this->OrgId);

        app_response(200, $rs);
    }

    /**
     * 房间统计
     * DateTime: 2024-03-14 10:28
     */
    public function totalRoom()
    {
        $rs = CheckinService::instance()->totalRoom($this->OrgId);

        app_response(200, $rs);
    }


    /**
     * 入住列表
     * DateTime: 2024-03-14 10:28
     */
    public function lists()
    {
        $this->Data['page'] = $this->Data['page'] ?? 1;
        $this->Data['page_size'] = $this->Data['page_size'] ?? 10;

        $rs = CheckinService::instance()->lists($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 新增、更新入住
     * DateTime: 2024-03-14 10:28
     */
    public function save()
    {
        $validate = new CheckinValidate();
        if (empty($this->Data['PERSON_TYPE'])) {
            app_exception('人员类型必须');
        }
        if (!empty($this->Data['ID'])) {
            //编辑
            $result = $validate->scene('edit')->check($this->Data);
            if (!$result) {
                app_exception($validate->getError());
            }
            $rs = CheckinService::instance()->editCheckin($this->Data);
        } else {
            //新增
            if ($this->Data['PERSON_TYPE'] == 'TEMP_PERSON') {
                $result = $validate->scene('add_temp')->check($this->Data);
            } else {
                $result = $validate->scene('add')->check($this->Data);
            }
            if (!$result) {
                app_exception($validate->getError());
            }
            $rs = CheckinService::instance()->addCheckin($this->Data);
        }
        app_response(200, $rs);
    }

    /**
     * 房间入住列表
     * DateTime: 2024-03-14 10:34
     */
    public function roomCheckin()
    {
        if (empty($this->Data['ROOM_ID'])) app_exception('请求参数不能为空');

        $rs = CheckinService::instance()->roomCheckin($this->Data['ROOM_ID']);

        app_response(200, $rs);
    }

    /**
     * 钥匙分配
     * DateTime: 2024-03-14 10:34
     */
    public function setKeys()
    {
        if (empty($this->Data['ID'])) app_exception('请求参数不能为空');

        $rs = CheckinService::instance()->setKeys($this->Data);

        app_response(200, $rs);
    }

    /**
     * 退宿确认
     * DateTime: 2024-03-14 18:56
     */
    public function preCheckout()
    {
        if (empty($this->Data['ID'])) app_exception('请求参数不能为空');

        $rs = CheckinService::instance()->preCheckout($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 退宿
     * DateTime: 2024-03-14 18:56
     */
    public function checkout()
    {
        if (empty($this->Data['ID'])) app_exception('请求参数不能为空');

        $rs = FeeService::instance()->checkout($this->Data, $this->User);

        app_response(200, $rs);
    }

    /**
     * 换宿
     * DateTime: 2024-06-03 9:20
     */
    public function changeOut()
    {
        if (empty($this->Data['CHECK_ID'])) app_exception('请求参数不能为空');

        $rs = CheckinService::instance()->changeOut($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 导出
     * DateTime: 2024-03-15 14:14
     */
    public function export()
    {
        $rs = CheckinService::instance()->export($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 房间详情
     * DateTime: 2024-04-03 14:15
     */
    public function info()
    {
        if (empty($this->Data['ID'])) app_exception('请求参数不能为空');

        $rs = CheckinService::instance()->info($this->OrgId,$this->Data['ID']);

        app_response(200, $rs);
    }

    /**
     * 访客详情
     * DateTime: 2024-04-03 14:15
     */
    public function visitInfo()
    {
        if (empty($this->Data['ID_CARD'])) app_exception('请求参数不能为空');

        $rs = CheckinService::instance()->visitInfo($this->Data['ID_CARD']);

        app_response(200, $rs);
    }

    public function infoByNo()
    {
        if (empty($this->Data['EMP_NO'])) app_exception('工号不能为空');

        $rs = CheckinService::instance()->infoByNo($this->Data['EMP_NO']);

        app_response(200, $rs);
    }

    public function importCheck()
    {
        if (empty($this->Data['file']) || empty($this->OrgId)) {
            app_exception('请求参数不能为空');
        }
        $rs = HandleService::instance()->importCheck($this->OrgId, $this->Data['file']);

        app_response(200, $rs);
    }

    /**
     * 批量更新状态
     * DateTime: 2025/4/17 22:24
     */
    public function modify()
    {
        $validate = new CheckinValidate();
        $result = $validate->scene('cancel')->check($this->Data);
        if (!$result) {
            app_exception($validate->getError());
        }
        $rs = CheckinService::instance()->modifyCheckin($this->Data['CHECK_IDS'], ['STATE'=>$this->Data['STATE']]);

        app_response(200, $rs);
    }
}