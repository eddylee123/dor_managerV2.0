<?php


namespace app\api\service\server;


use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\model\record\CheckinOther;
use app\api\model\record\CheckinRecord;
use app\api\model\view\LedgerRoom;
use app\api\service\BaseService;
use app\api\service\fee\ElectricService;
use app\api\service\user\CheckinService;

class TaskService extends BaseService
{
    protected $actionModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;
    protected $ledgerRoomModel;
    protected $checkinModel;
    protected $checkinOther;

    public function __construct()
    {
        $this->actionModel = new Action();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
        $this->ledgerRoomModel = new LedgerRoom();
        $this->checkinModel = new CheckinRecord();
        $this->checkinOther = new CheckinOther();
    }

    /**
     * 自动计算电费
     * @param string $orgId
     * @return true
     * DateTime: 2025/4/17 22:32
     */
    public function autoCal(string $orgId)
    {
        set_time_limit(0);
        $list = $this->ledgerRoomModel
            ->where('DAYS', '>', 0)
            ->where('RECORD_DATA', '>', 0)
            ->where('STATUS','<>', 'CAL_YES')
            ->where('ORG_ID', '=', $orgId)
            ->where('CREATE_TIME', '>', date('Y-m-01 00:00:00'), strtotime("-1 month"))
            ->field('ID,E_ID,BEGIN_TIME,END_TIME,RECORD_DATA')
            ->limit(0,700)
            ->select();
        $list = collection($list)->toArray();

        $ckSer = new CheckinService();
        $calArr = $upIds = [];
        foreach ($list as $val) {
            $record = bcdiv($val['RECORD_DATA'], 100);
            $records = $ckSer->getRoomPre($val['E_ID'], $record);
            $calArr[] = [
                'ROOM_ID' => $val['E_ID'],
                'BEGIN_TIME' => $val['BEGIN_TIME'],
                'END_TIME' => date('Y-m-d 23:59:59', strtotime($val['END_TIME'])),
                'RECORD_DATA' => $records,
            ];
            $upIds[] = [
                'ID' => $val['ID'],
                'STATUS' => 'CAL_YES',
            ];
        }
        //电费更新
        if (!empty($calArr)) {
            $res = ElectricService::instance()->calRoom($orgId, $calArr);
        }
        //更新已处理电费
        $this->actionModel->saveAll($upIds);

        return true;
    }

    /**
     * 清除过期预约
     * @return true
     * DateTime: 2025/4/18 00:06
     */
    public function clearCheckin()
    {
        $dateStr = date('Y-m-d 00:00:00');
        $list = $this->checkinModel
            ->where('STATE', '=', 'WAIT_CHECKIN')
            ->where('PRE_CHECKIN_DATE','<', $dateStr)
            ->select();

        if (!empty($list)) {
            $list = collection($list)->toArray();
            $upIds = [];
            foreach ($list as $val) {
                $upIds[] = [
                    'ID' => $val['ID'],
                    'STATE' => 'DONE',
                ];
            }
            $this->checkinModel->saveAll($upIds);
        }

        return true;
    }
}