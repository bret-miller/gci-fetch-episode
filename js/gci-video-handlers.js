function removeQueryString() {
	var query = window.location.search.substring(1)
	if(query.length) {
		if(window.history != undefined && window.history.pushState != undefined) {
			window.history.pushState({}, document.title, window.location.pathname);
		}
	}
}
function modalSize() {
	var windowHeight = $(window).height();
	if ($('.modal.transcript .content').length > 0) {
		var modalPadding = (windowHeight*0.8) - $('.modal.transcript header').outerHeight();
		$('.modal.transcript .content').css('height',modalPadding + 'px');
	}
}
$(document).ready(function() {
	//$('.modal-transcript').html($('.printonly.transcript').html());
	var vidIframe = $('.media-content .video-embed').html();
	var audioEmbed = $('.media-content .audio-embed').html();
	var vidplid = $(".media-content .video-embed .mejs-container").attr('id');
	var vidplayer = mejs.players[vidplid];
	var audplid = $(".media-content .audio-embed .mejs-container").attr('id');
	var audplayer = mejs.players[audplid];
	
	var checkMediaType = getParameterByName('m');
	if (checkMediaType == 'a') {
		$('.video-embed').hide();
		$('.audio-embed').show();
	} else {
		var vel = $('.video-embed').html();
		var ael = $('.audio-embed').html();
		if (!vel) { vel = ''; }
		if (!ael) { ael = ''; }
		if ((!vel.match('<div.*')) && (ael.match('<audio.*'))) {
			$('.video-embed').hide();
			$('.audio-embed').show();
		} else {
			$('.media-content .audio-embed').hide();
		}
	}
	$('.media-content .link.watch').click(function() {
		if (!$('.video-embed').is(':visible')) {
			//$('.audio-embed').remove();
			//$('.media-content').prepend('<div class="video-embed">' + vidIframe + '</div>');
			audplayer.pause();			
			$('.media-content .audio-embed').hide();
			$('.media-content .video-embed').show();
			vidplayer.play();
			$('html,body').animate({scrollTop:($('.media-content').position().top - 100)},200);
			removeQueryString();
		}
	});
	$('.media-content .link.listen').click(function() {
		if (!$('.audio-embed').is(':visible')) {
			//$('.video-embed').remove();
			//$('.media-content').prepend('<div class="audio-embed">' + audioEmbed + '</div>');
			vidplayer.pause();			
			$('.media-content .video-embed').hide();
			$('.media-content .audio-embed').show();
			audplayer.play();			
			$('html,body').animate({scrollTop:($('.media-content').position().top - 100)},200);
			removeQueryString();
		}
	});
	$('.media-content .link.options').click(function() {
		if ($(this).children('ul').is(':visible')) {
			$(this).children('ul').slideUp();
		} else {
			$(this).children('ul').slideDown();
		}
	});
	
	//adjust height of container so all link options show
	var mediapos = $('.media-content').prev().offset().top;
	var linkpos = $('.media-content .link.options').offset().top;
	var linkheight = $('.media-content .link.options ul').height();
	var contheight = linkpos-mediapos+linkheight;
	$('.media-content').parent().parent().css('min-height',contheight+'px');
	
	$('.media-content .link.transcript').click(function() {
		$('.modal-bg').show();
		$('.modal.transcript').show();
		modalSize();
	});
	$(window).resize(function() {
		modalSize();
	});
});
