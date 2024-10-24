<?php


namespace app\api\service\user;


use app\api\service\api\CommonService;
use app\api\service\BaseService;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use think\Db;
use think\Exception;

class HandleService extends BaseService
{
    public function importCheck(string $orgId, string $file)
    {
        $filePath = CommonService::instance()->getObject($file);

        if (!is_file($filePath)) {
            app_exception('上传文件未找到');
        }
        //实例化reader
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        if (!in_array($ext, ['csv', 'xls', 'xlsx'])) {
            app_exception('未知的文件格式');
        }
        if ($ext === 'csv') {
            $fileO = fopen($filePath, 'r');
            $filePath = tempnam(sys_get_temp_dir(), 'import_csv');
            $fp = fopen($filePath, "w");
            $n = 0;
            while ($line = fgets($fileO)) {
                $line = rtrim($line, "\n\r\0");
                $encoding = mb_detect_encoding($line, ['utf-8', 'gbk', 'latin1', 'big5']);
                if ($encoding != 'utf-8') {
                    $line = mb_convert_encoding($line, 'utf-8', $encoding);
                }
                if ($n == 0 || preg_match('/^".*"$/', $line)) {
                    fwrite($fp, $line . "\n");
                } else {
                    fwrite($fp, '"' . str_replace(['"', ','], ['""', '","'], $line) . "\"\n");
                }
                $n++;
            }
            fclose($fileO) || fclose($fp);

            $reader = new Csv();
        } elseif ($ext === 'xls') {
            $reader = new Xls();
        } else {
            $reader = new Xlsx();
        }

        //操作条数
        $error = $success = $all = 0;

        //加载文件
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(0);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        //操作条数
        $error = $success = $all = 0;
        $time = date('Y-m-d H:i:s');
        $errArr = $calArr = [];
        for ($currentRow = 2; $currentRow <= $allRow; $currentRow++) {
            $houseC = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $room = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());
            $roomType = trim($currentSheet->getCellByColumnAndRow(6, $currentRow)->getValue());
            $bed = trim($currentSheet->getCellByColumnAndRow(7, $currentRow)->getValue());
            $sexC = trim($currentSheet->getCellByColumnAndRow(8, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(9, $currentRow)->getValue());
            $name = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $checkinTime = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            $tel = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $key = intval($currentSheet->getCellByColumnAndRow(15, $currentRow)->getValue());
            $idCard = intval($currentSheet->getCellByColumnAndRow(16, $currentRow)->getValue());
            $remark = trim($currentSheet->getCellByColumnAndRow(21, $currentRow)->getValue());

            $all++;
            if (empty($room)) continue;
            !empty($houseC) && $house = substr($houseC, 0, 1);
            !empty($checkinTime) && $checkinTime = format_time($checkinTime);

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
            if (empty($roomId) || empty($bedId)) {
                continue;
            }

            try {
                //入住
                if (!empty($checkinTime)) {
                    if (!empty($emp)) {

                        $checkIs = $this->checkinModel
                            ->where(['PERSON_ID' => $emp])
                            ->value('ID');
                        if (!empty($checkIs)) {
                            continue;
                        }
                        //员工
                        $checkinData = [
                            'ROOM_ID' => $roomId,
                            'BED_ID' => $bedId,
                            'PERSON_ID' => $emp,
                            'PERSON_TYPE' => 'BASE_PERSON',
                            'CHECKIN_DATE' => format_time($checkinTime),
                            'ASSIGN_KEYS' => $key,
                            'RETURN_KEYS' => 0,
                            'STATE' => 'CHECKIN',
                            'ORG_ID' => $orgId,
                            'REMARK' => $remark ?? '',
                            'CREATE_TIME' => $time
                        ];
                    } elseif (!empty($idCard)) {
                        //访客
                        $visitData = [
                            'USERNAME' => $name,
                            'ID_CARD' => $idCard,
                            'TEL' => $tel,
                            'SEX' => $sexC,
                            'SOURCE' => $roomType,
                            'CREATE_TIME' => date('Y-m-d H:i:s'),
                        ];
                        //是否存在旧记录
                        $visitInfo = $this->visitorModel
                            ->where('ID_CARD', $idCard)
                            ->find();
                        if (!empty($visitInfo)) {
                            $rs1 = $this->visitorModel
                                ->where('ID_CARD', $idCard)
                                ->update($visitData);
                            if (!$rs1) {
                                throw new Exception('访客信息操作失败');
                            }
                            $visitId = $visitInfo['ID'];
                        } else {
                            $visitId = $this->visitorModel->insertGetId($visitData);
                        }
                        $checkIs = $this->checkinModel
                            ->where(['PERSON_ID' => $visitId])
                            ->value('ID');
                        if (!empty($checkIs)) {
                            continue;
                        }

                        $checkinData = [
                            'ROOM_ID' => $roomId,
                            'BED_ID' => $bedId,
                            'PERSON_ID' => $visitId,
                            'PERSON_TYPE' => 'TEMP_PERSON',
                            'CHECKIN_DATE' => format_time($checkinTime),
                            'ASSIGN_KEYS' => $key,
                            'RETURN_KEYS' => 0,
                            'STATE' => 'CHECKIN',
                            'ORG_ID' => $orgId,
                            'CREATE_TIME' => $time
                        ];
                    }
//                    var_dump($checkinData);
                    $checkin = $this->checkinModel->insert($checkinData);
                    if (!$checkin) {
                        throw new Exception();
                    }
                    $success++;
                }

            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
                continue;
            }
        }
        //删除上传文件
        unlink($filePath);

        $msg = sprintf("本次上传共%d条，成功%d条", $all, $success);
        return array_merge(['MSG'=>$msg]);

    }

}