(function(global) {
    var i18n = {
        data: {},

        // 尝试从本地缓存读取
        init: function(url) {
            var cache = null;
            try {
                cache = localStorage.getItem('i18n_lang_data');
            } catch (e) {
                console.warn('localstorage is disabled', e);
            }

            if (cache) {
                try {
                    this.data = JSON.parse(cache);
                } catch (e) {
                    console.warn('json decode error', e);
                    this.load(url);
                }
            } else {
                this.load(url);
            }
        },

        // 加载语言包（从服务器）
        load: function(url) {
            var self = this;
            $.ajax({
                url: url,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (response.status === 200){
                        self.data = response.data;
                    }
                    try {
                        localStorage.setItem('i18n_lang_data', JSON.stringify(response.data));
                    } catch (e) {
                        console.warn('error', e);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('error', status, error);
                }
            });
        },

        // 翻译方法
        t: function(key) {
            return this.data[key] || key;
        }
    };

    // 全局挂载
    global.i18n = i18n;
    global.i18nLang = function(key) {
        return i18n.t(key);
    };

})(window);

function getCookie(name) {
    var cookieArr = document.cookie.split(';');
    for (var i = 0; i < cookieArr.length; i++) {
        var cookie = cookieArr[i].trim(); // 去除前后空格
        if (cookie.indexOf(name + '=') === 0) {
            return decodeURIComponent(cookie.substring(name.length + 1));
        }
    }
    return null; // 没找到返回null
}