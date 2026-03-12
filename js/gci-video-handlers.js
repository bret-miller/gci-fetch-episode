var gcivplayers=[];
var gciActivePlayer;
function removeQueryString() {
	var query = window.location.search.substring(1)
	if(query.length) {
		if(window.history != undefined && window.history.pushState != undefined) {
			window.history.pushState({}, document.title, window.location.pathname);
		}
	}
}
function modalSize() {
	var windowHeight = jQuery(window).height();
	if (jQuery('.modal.transcript .content').length > 0) {
		var modalPadding = (windowHeight*0.8) - jQuery('.modal.transcript header').outerHeight();
		jQuery('.modal.transcript .content').css('height',modalPadding + 'px');
		var windowWidth = jQuery(window).width();
		var modalWidth = jQuery('.modal.transcript .inner').width();
		var modalLeft = parseInt(((windowWidth-modalWidth)/2)-1);
		jQuery('.modal.transcript').css('left',modalLeft + 'px');
	}
	
}
function gci_vidhdl_get_players(thisel) {
	var players=[];
	var vidplid = jQuery(thisel.parentElement.parentElement).find(".video-embed mediaelementwrapper").attr('id');
	if (vidplid.startsWith('gcivplayer_')) {
		vidplayer = gcivplayers[vidplid];
	} else {
		var vidplid = jQuery(thisel.parentElement.parentElement).find(".video-embed .mejs-container").attr('id');
		var vidplayer = mejs.players[vidplid];
	}
	players['video']=vidplayer;
	var audplid = jQuery(thisel.parentElement.parentElement).find(".audio-embed .mejs-container").attr('id');
	var audplayer = mejs.players[audplid];
	players['audio']=audplayer;
	return players;
}
if ( typeof getParameterByName == 'undefined' ) {
	getParameterByName = function(name, url) {
		if (!url) url = window.location.href;
		name = name.replace(/[\[\]]/g, "\\$&");
		var regex = new RegExp("[?&]" + name + "(=([^&#]*)|&|#|$)"),
			results = regex.exec(url);
		if (!results) return null;
		if (!results[2]) return '';
		return decodeURIComponent(results[2].replace(/\+/g, " "));
	};
}

jQuery(document).ready(function($) {
	$=jQuery; // Make $ function available globally
	//jQuery('.modal-transcript').html(jQuery('.printonly.transcript').html());
	var vidIframe = jQuery('.media-content .video-embed').html();
	var audioEmbed = jQuery('.media-content .audio-embed').html();
	var mplayers = [];
	
	var checkMediaType = getParameterByName('m');
	if (checkMediaType == 'a') {
		jQuery('.video-embed').hide();
		jQuery('.audio-embed').show();
	} else {
		jQuery('.media-content').each(function() {
			var vel = jQuery(this).children('.video-embed').html();
			var ael = jQuery(this).children('.audio-embed').html();
			if (!vel) { vel = ''; }
			if (!ael) { ael = ''; }
			if ((!vel.match('<div.*')) && (ael.match('<audio.*'))) {
				jQuery(this).children('.video-embed').hide();
				jQuery(this).children('.audio-embed').show();
			} else {
				jQuery(this).children('.media-content .audio-embed').hide();
			}
		});
	}
	jQuery('.media-content .link.watch').click(function() {
		if (!jQuery(this.parentElement.parentElement).find('.video-embed').is(':visible')) {
			mplayers = gci_vidhdl_get_players(this);
			//jQuery('.audio-embed').remove();
			//jQuery('.media-content').prepend('<div class="video-embed">' + vidIframe + '</div>');
			mplayers['audio'].pause();			
			jQuery(this.parentElement.parentElement).find('.audio-embed').hide();
			jQuery(this.parentElement.parentElement).find('.video-embed').show();
			mplayers['video'].play();
			jQuery('html,body').animate({scrollTop:(jQuery('.media-content').position().top - 100)},200);
			removeQueryString();
		}
	});
	jQuery('.media-content .link.listen').click(function() {
		if (!jQuery(this.parentElement.parentElement).find('.audio-embed').is(':visible')) {
			mplayers = gci_vidhdl_get_players(this);
			//jQuery('.video-embed').remove();
			//jQuery('.media-content').prepend('<div class="audio-embed">' + audioEmbed + '</div>');
			mplayers['video'].pause();			
			jQuery(this.parentElement.parentElement).find('.video-embed').hide();
			jQuery(this.parentElement.parentElement).find('.audio-embed').show();
			mplayers['audio'].play();			
			jQuery('html,body').animate({scrollTop:(jQuery('.media-content').position().top - 100)},200);
			removeQueryString();
		}
	});
	jQuery('.media-content .link.options').click(function() {
		if (jQuery(this).children('ul').is(':visible')) {
			jQuery(this).children('ul').slideUp();
		} else {
			jQuery(this).children('ul').slideDown();
		}
	});
	
	//adjust height of container so all link options show
	var meltop = jQuery('.media-content').prev();
	if (!meltop.length) {
		meltop = jQuery('.media-content').parent();
	}
	if (meltop.length) {
		var mediapos = meltop.offset().top;
		var linkel = jQuery('.media-content .link.options');
		if (linkel.length) {
			var linkpos = jQuery(linkel).offset().top;
			var linkheight = jQuery('.media-content .link.options ul').height();
			var contheight = linkpos-mediapos+linkheight;
			jQuery('.media-content').parent().parent().css('min-height',contheight+'px');
		}
	}
	
	jQuery('.media-content .link.transcript').click(function() {
		jQuery('.modal-bg').show();
		var gcividid = jQuery(this).parent().parent().attr('id');
		var gcividtransquery = '.modal.transcript.'+gcividid
		jQuery(gcividtransquery).show();
		modalSize();
	});
	
		
	//close modals
	jQuery('.modal.transcript .close-btn').click(function() {
		jQuery('.modal-bg').hide();
		jQuery(this).parents('.modal').hide();
	});

	jQuery(window).resize(function() {
		modalSize();
	});
	
	jQuery('video').each( function(){ 
		if (this.id.startsWith('gcivplayer_')) {
			new MediaElement(this.id, {"youtube":{"rel":0,"autoplay":0},success: function(media, domNode) {
				media.addEventListener('play', function() {
					console.log('yeah, it is playing!');
				}, false);
				gcivplayers[media.id]=media;
			}});
		}
	});
	
	//disable mejs controls for YouTube so YouTube controls show
	setTimeout(function(){
	for (var p in mejs.players) { 
		if('youtube' in mejs.players[p].options) {
			jQuery('div#'+p+' .mejs-controls').hide();
		} 
	}
	},500);
	
	var ml = jQuery('.gcividlistitem');
	var mlh = parseInt(jQuery(ml[ml.length-1]).find('ul').height());
	if (mlh>10) {
		mlh = mlh + 30;
		var lmb = jQuery('.btn.pjs_loadmore');
		if (lmb.length) {
			mlh = mlh - parseInt(lmb.height()) - 60;
		}
		if (mlh>0) {
			jQuery('.gcivl-end-list').css('margin-bottom',mlh.toString()+'px');
		}
	}
});

// Media list item functions for category pages

// Play audio
function gciAudPlay(vid,vfile) {
	if (gciActivePlayer) {
		gciActivePlayer.pause();
	}
	var playercode = '<audio src="'+vfile+'" style="width:100%;"></audio>';
	var playerEl = '#gcivl-aplayer-'+vid;
	jQuery(playerEl+' .player').html(playercode);
	jQuery(playerEl+' .player audio').mediaelementplayer({
		iconSprite: '/images/mejs-controls.svg',
		success: function(mediaElement, originalNode, instance) {
			gciActivePlayer=instance;
			instance.play();
		}
	});

	jQuery(playerEl).show();
}

// Play video
function gciVidPlay(vid,vfile) {
	if (gciActivePlayer) {
		gciActivePlayer.pause();
	}
	var vidTitle = jQuery('.gcividlistitem[data-vid='+vid+'] h2').html();
	if (!vidTitle) { vidTitle = 'Watch Program'; }
	var ww = window.innerWidth;
	var wh = window.innerHeight;
	var hh='75';
	var h;
	var w;
	var p;
	if ((ww < 750) || (wh < 400)) {
		w = Math.round(ww*0.98);
		h = Math.round(wh*0.98);
		p='center top+';
	} else {
		var mw=Math.round(ww*0.95);
		var xw=800;
		if (mw<xw) { w=mw; } else { w=xw; }
		h=Math.round((wh-hh)*0.99);
		p='center top+'+hh;
	}
	var s={width:w,height:h,headerHeight:hh,position:p};
	var d=jQuery('.gcivl-vplayer').dialog({
			width:s.width,
			height:s.height,
			modal:true,
			position:{ my:'center top',at:s.position,of:window },
			title:vidTitle
		});
	d.dialog('option','close',function() {
		if (gciActivePlayer) {
			gciActivePlayer.pause();
			gciActivePlayer.remove();
			gciActivePlayer=false;
			jQuery('.gcivl-vplayer .player').html('');
		}
		d.dialog('destroy');
	});
	maxw=jQuery('.gcivl-vplayer').width();
	maxh=jQuery('.gcivl-vplayer').height();
	var ifw=maxw;
	var ifh=Math.floor(maxw/16*9);
	if (ifh > maxh) {
		ifh=maxh;
		ifw=Math.floor(maxh/9*16);
	}
	var playercode = '';
	if (vfile.substring(0,5) == 'https') {
		vidurl = vfile;
		vidrend = ['html5','native_dash'];
	} else {
		vidurl = 'https://www.youtube.com/watch?v='+vfile;
		vidrend = ['youtube_iframe'];
	}
	playercode = '<video src="'+vidurl+'" style="width:'+ifw+'px;height:'+ifh+'px;" height="'+ifh+'" width="'+ifw+'"></video>';
	jQuery('.gcivl-vplayer .player').html(playercode);
	var playeropt = {
		videoWidth: ifw,
		videoHeight: ifh,
		iconSprite: '/images/mejs-controls.svg',
		renderers: vidrend,
		success: function(mediaElement, originalNode, instance) {
			gciActivePlayer=instance;
			instance.play();
		}
	};
	jQuery('.gcivl-vplayer .player video').mediaelementplayer(playeropt);
	d.dialog('option',{height:'auto'});
}

// Display transcript
function gciVidRead(vid) {
	var vidTitle = jQuery('.gcividlistitem[data-vid='+vid+'] h2').html();
	if (!vidTitle) { vidTitle = 'Program Transcript'; }
	var vidText = jQuery('#gcivl-transcript-'+vid).html();
	jQuery('.gcivl-transcript h1').html(vidTitle);
	jQuery('.gcivl-transcript .content').html(vidText);
	jQuery('.gcivl-transcript').show();
	modalSize();
}

// Show download options
function gciVidToggleDownload(vid) {
	var downloadEl = '#gcivl-download-'+vid;
	if (jQuery(downloadEl).is(':visible')) {
		jQuery(downloadEl).slideUp();
	} else {
		jQuery(downloadEl).slideDown();
	}
}
