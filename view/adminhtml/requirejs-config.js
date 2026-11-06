var config = {
    paths: {
        'cantojs': 'DamConsultants_Cmcpro/js/canto',
        'select2': 'DamConsultants_Cmcpro/js/select2',
        'cantoUniversalConnector': 'DamConsultants_Cmcpro/js/cantoUniversalConnector'
    },
    shim: {
        'cantojs': {
            deps: ['jquery']
        },
        'select2': {
            deps: ['jquery']
        },
        'cantoUniversalConnector': {
            deps: ['jquery']
        },
    },
    map: {
        '*': {
            'Magento_PageBuilder/template/form/element/html-code.html': 'DamConsultants_Cmcpro/template/form/element/html-code.html',
            'Magento_PageBuilder/js/form/element/html-code': 'DamConsultants_Cmcpro/js/form/element/html-code',
            'Magento_PageBuilder/template/content-type/video/default/master.html': 'DamConsultants_Cmcpro/template/content-type/video/default/master.html',
            'Magento_PageBuilder/template/content-type/video/default/preview.html': 'DamConsultants_Cmcpro/template/content-type/video/default/preview.html',
        },
    }
};