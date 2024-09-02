<?php


namespace app\api\controller\user;


use app\api\controller\BaseController;
use app\api\service\fee\FeeService;
use app\api\service\server\TaskService;
use app\api\validate\FeeValidate;

class Fee extends BaseController
{
    public function __construct()
    {
        parent::_initialize();
    }

    /**
     * 员工结算列表
     * DateTime: 2024-03-16 14:38
     */
    public function empList()
    {
        $this->Data['page'] = $this->Data['page'] ?? 1;
        $this->Data['page_size'] = $this->Data['page_size'] ?? 10;

        $rs = FeeService::instance()->empList($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    public function roomList()
    {
        $this->Data['page'] = $this->Data['page'] ?? 1;
        $this->Data['page_size'] = $this->Data['page_size'] ?? 10;

        $rs = FeeService::instance()->roomList($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 电费导入
     * DateTime: 2024-03-16 14:39
     */
    public function import()
    {
        if (empty($this->Data['file']) || empty($this->OrgId)) {
            app_exception('请求参数不能为空');
        }
        $rs = FeeService::instance()->import($this->OrgId, $this->Data['file']);

        app_response(200, $rs);
    }

    /**
     * 导出
     * DateTime: 2024-03-15 14:14
     */
    public function export()
    {
        $rs = FeeService::instance()->export($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 批量修改度数
     * DateTime: 2024-03-19 17:24
     */
    public function editMulti()
    {
        $validate = new FeeValidate();
        if (empty($this->Data)) {
            app_exception('请求参数异常');
        }

        foreach ($this->Data as &$v) {
            $result = $validate->scene('multi')->check($v);
            if (!$result) {
                app_exception($validate->getError());
            }

        }

        $rs = FeeService::instance()->editMulti($this->Data);

        app_response(200, $rs);
    }

    /**
     * 电费按月导出
     * DateTime: 2024-06-27 21:23
     */
    public function exportMonth()
    {
        $rs = FeeService::instance()->exportMonth($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 电费自动计算
     * DateTime: 2024-07-21 23:19
     */
    public function autoCal()
    {
        $rs = TaskService::instance()->autoCal('06');

        app_response(200, $rs);
    }
}