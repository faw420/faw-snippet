import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';


function ComponentsList() {
	const [isLoading, setIsLoading] = useState(true);
	const [snippetsList, setSnippetsList] = useState([]);
	useEffect(() => {
		const fetchSnippets = async () => {
			try {
				const response = await apiFetch({
					path: '/faw-snippet/v1/snippets'
				});

				setSnippetsList(response.items);
			} catch (error) {
				console.error('Failed to fetch snippets:', error);
			} finally {
				setIsLoading(false);
			}
		};

		fetchSnippets();
	}, []);

	return (
		isLoading ? <h2>Loading...</h2> : <h1>ComponentsList</h1>
	);
}

export default ComponentsList;