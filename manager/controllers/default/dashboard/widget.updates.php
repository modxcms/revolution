<?php

use MODX\Revolution\modX;
use MODX\Revolution\modDashboardWidgetInterface;
use MODX\Revolution\Processors\SoftwareUpdate\GetList as SoftwareUpdateGetList;
use MODX\Revolution\Smarty\modSmarty;
use MODX\Revolution\SoftwareUpdate\UpdateCache;

/**
 * @package modx
 * @subpackage dashboard
 */
class modDashboardWidgetUpdates extends modDashboardWidgetInterface
{
    public $updatesCacheExpire = 3600;

    /**
     * @return string
     * @throws Exception
     */
    public function render()
    {
        $data = UpdateCache::getData($this->modx);
        if (empty($data)) {
            $data = [
                'modx' => [],
                'extras' => []
            ];

            $modxUpdatesProcessor = new SoftwareUpdateGetList($this->modx);
            $modxData = $modxUpdatesProcessor->run()->getObject();
            if (is_array($modxData) && array_key_exists('updateable', $modxData)) {
                $data['modx'] = $modxData;
            }

            $extrasUpdatesProcessor = new SoftwareUpdateGetList($this->modx, ['softwareType' => 'extras']);
            $extrasData = $extrasUpdatesProcessor->run()->getObject();
            if (is_array($extrasData) && array_key_exists('updateable', $extrasData)) {
                $data['extras'] = $extrasData;
            }

            UpdateCache::setData($this->modx, $data, $this->updatesCacheExpire);
        }

        $this->modx->getService('smarty', modSmarty::class);
        $this->modx->smarty->assign('can_upgrade_core', $this->modx->hasPermission('upgrade_core'));
        $this->modx->smarty->assign('can_manage_packages', $this->modx->hasPermission('packages'));
        $this->modx->smarty->assign('can_workspaces', $this->modx->hasPermission('workspaces'));
        foreach ($data as $key => $value) {
            $this->modx->smarty->assign($key, $value);
        }

        return $this->controller->fetchTemplate('dashboard/updates.tpl');
    }
}

return 'modDashboardWidgetUpdates';
